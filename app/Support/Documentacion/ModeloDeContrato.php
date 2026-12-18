<?php

namespace App\Support\Documentacion;

use App\Services\Documentos\GeneradorContrato;
use App\Services\Documentos\RenderDocumento;
use App\Support\Documentos\ModelosContrato;
use App\Support\Documentos\Resaltado;

/**
 * Un modelo de contrato para LEER en la Documentación (18/12/2026, Antony:
 * «un botón que levante los modelos con un visualizador, pero solo lectura,
 * nada de editar»).
 *
 * Es el texto que emite «Generar Contrato» —el mismo motor de cláusulas y la
 * misma vista previa—, armado con un contrato de muestra que no es de nadie:
 * donde iría un dato del cliente, del préstamo o del vehículo sale su nombre
 * entre corchetes («[PLACA]»), en rojo como en la vista previa. No lee la base
 * de datos y no guarda nada.
 *
 * Los datos fijos de la empresa (acreedor, apoderada, usuaria del SIGM,
 * representantes) tampoco salen: la Documentación la abre cualquier usuario y
 * esos son nombres, documentos y domicilios de personas. Van entre corchetes,
 * en negro, como todo lo que el contrato no cambia.
 */
final class ModeloDeContrato
{
    /**
     * Valores de relleno para los datos que el contrato exige como número o
     * como fecha (no admiten un texto entre corchetes). Se arma el contrato
     * con ellos y, ya escrito, se cambia lo que cada uno imprimió por su
     * marcador — ver html(). Son distintos entre sí para no confundirse.
     */
    private const IMPORTES = [
        'valor_bien' => [1.0, 'VALOR DEL VEHÍCULO'],
        'obligacion' => [2.0, 'MONTO DEL PRÉSTAMO'],
        'monto_maximo' => [3.0, 'MONTO MÁXIMO DE LA GARANTÍA'],
        'cuota' => [4.0, 'IMPORTE DE LA CUOTA'],
    ];

    private const VALOR_PRIMER_VEHICULO = 5.0;

    private const CUOTAS = 987;

    private const FECHA = '2000-01-01';

    /** El documento completo (HTML) del modelo, listo para mostrarse en el visor. */
    public static function html(string $clave): string
    {
        $muestra = self::muestra($clave);
        $html = RenderDocumento::html($muestra, 'contrato', 'previa');

        foreach (self::marcadores($muestra) as $impreso => $marcador) {
            $html = str_replace(
                (string) Resaltado::dato($impreso, true),
                (string) Resaltado::dato($marcador, true),
                $html,
            );
        }

        // Lo propio de leerlo en pantalla (en el celular, sin los márgenes del papel).
        return str_replace('</head>', view('documentos.pdf.estilos-modelo')->render().'</head>', $html);
    }

    /**
     * El contrato de muestra de un modelo, con la forma del que arma
     * GeneradorContrato::construirSnapshot().
     *
     * @return array<string, mixed>
     */
    public static function muestra(string $clave): array
    {
        $modelo = ModelosContrato::get($clave);

        $deudores = match ($modelo['personas']) {
            'empresa' => [self::empresa()],
            2 => [self::persona('M', ' 1'), self::persona('M', ' 2')],
            default => [self::persona($modelo['sexo'])],
        };
        $sexos = array_column($deudores, 'sexo');

        $bienes = [];
        foreach (ModelosContrato::slots($modelo['bienes']) as $i => $esFuturo) {
            $bienes[] = self::vehiculo(self::VALOR_PRIMER_VEHICULO + $i, $esFuturo);
        }

        return [
            'numero' => 'Modelo '.$modelo['nombre'],
            'modelo' => $clave,
            'redaccion' => GeneradorContrato::REDACCION,
            'conjunto' => ['juridica' => $modelo['personas'] === 'empresa', 'sexos' => $sexos],
            'deudores' => $deudores,
            'constantes' => self::empresaSinDatos(),
            'gps' => $modelo['gps'],
            'custodia' => $modelo['custodia'],
            'destino' => $modelo['destino'],
            'tercero' => $modelo['destino'] === 'tercero' ? [
                'nombre' => '[NOMBRES Y APELLIDOS DEL TERCERO]',
                'documentoTipo' => 'DNI',
                'dni' => '[N.° DE DOCUMENTO DEL TERCERO]',
                'banco' => '',
                'cuenta' => '[N.° DE CUENTA DEL TERCERO]',
                'motivo' => GeneradorContrato::motivoTercero($sexos),
            ] : null,
            'bienes' => $bienes,
            'montos' => array_map(fn (array $importe) => $importe[0], self::IMPORTES),
            'numCuotas' => self::CUOTAS,
            'frecuencia' => '',
            'fecha' => self::FECHA,
            'banco' => null,
            'cronograma' => ['filas' => [], 'total' => 0.0],
            'clausulas' => GeneradorContrato::clausulas($modelo['gps'], $modelo['custodia']),
            'clausulasAdicionales' => null,
        ];
    }

    /**
     * Lo que imprimió cada valor de relleno y el marcador que va en su lugar.
     *
     * @param  array<string, mixed>  $muestra
     * @return array<string, string>
     */
    private static function marcadores(array $muestra): array
    {
        $vm = GeneradorContrato::vmDesdeSnapshot($muestra);
        $importe = fn (string $cual): string => "S/ [{$cual}] ([EN LETRAS] SOLES)";

        $marcadores = [
            (string) $vm->numCuotas => '[N.° DE CUOTAS]',
            $vm->fechaSimple => '[FECHA DEL CONTRATO]',
        ];
        foreach (self::IMPORTES as $clave => [, $cual]) {
            $marcadores[$vm->monto($clave)] = $importe($cual);
        }
        foreach ($vm->bienes as $i => $bien) {
            $marcadores[$vm->montoDe($bien['valor'])] = $importe('VALOR DEL VEHÍCULO '.($i + 1));
        }

        return $marcadores;
    }

    /** @return array<string, mixed> */
    private static function persona(string $sexo, string $cual = ''): array
    {
        return [
            'esJuridica' => false,
            'sexo' => $sexo,
            'nombre' => "[NOMBRES Y APELLIDOS{$cual}]",
            'dni' => "[N.° DE DOCUMENTO{$cual}]",
            'documentoTipo' => 'DNI',
            'ruc' => null,
            'partida' => null,
            'oficinaRegistral' => null,
            'nacionalidad' => '[NACIONALIDAD]',
            'ocupacion' => '[OCUPACIÓN]',
            'estadoCivil' => '[ESTADO CIVIL]',
            // El mismo en los dos deudores: es la redacción de la maestra («AMBOS CON DOMICILIO EN…»).
            'domicilio' => '[DOMICILIO]',
            'correo' => "[CORREO ELECTRÓNICO{$cual}]",
            'gerente' => null,
        ];
    }

    /** @return array<string, mixed> */
    private static function empresa(): array
    {
        return [
            'esJuridica' => true,
            'sexo' => 'F',
            'nombre' => '[RAZÓN SOCIAL]',
            'dni' => null,
            'ruc' => '[N.° DE RUC]',
            'partida' => '[N.° DE PARTIDA REGISTRAL]',
            'oficinaRegistral' => '[OFICINA REGISTRAL]',
            'nacionalidad' => null,
            'ocupacion' => null,
            'estadoCivil' => null,
            'domicilio' => '[DOMICILIO DE LA EMPRESA]',
            'correo' => '[CORREO ELECTRÓNICO]',
            'gerente' => [
                'sexo' => 'M',
                'nombre' => '[NOMBRES Y APELLIDOS DEL GERENTE GENERAL]',
                'documentoTipo' => 'DNI',
                'dni' => '[N.° DE DOCUMENTO DEL GERENTE GENERAL]',
                'banco' => '',
                'cuenta' => '',
                'nacionalidad' => '[NACIONALIDAD]',
                'ocupacion' => '[OCUPACIÓN]',
                'estadoCivil' => '[ESTADO CIVIL]',
                'domicilio' => '[DOMICILIO DEL GERENTE GENERAL]',
            ],
        ];
    }

    /** @return array<string, mixed> */
    private static function vehiculo(float $valor, bool $esFuturo): array
    {
        return [
            'placa' => '[PLACA]',
            'marca' => '[MARCA]',
            'modelo' => '[MODELO]',
            'motor' => '[N.° DE MOTOR]',
            'serie' => '[N.° DE SERIE]',
            'categoria' => '[CATEGORÍA]',
            'anio' => '[AÑO]',
            'carroceria' => '[CARROCERÍA]',
            'color' => '[COLOR]',
            'combustible' => '[COMBUSTIBLE]',
            'valor' => $valor,
            'esFuturo' => $esFuturo,
            // Los mismos en los dos vehículos futuros: es la redacción de la maestra (una sola acta).
            'kardex' => $esFuturo ? '[N.° DE KÁRDEX]' : null,
            'notario' => $esFuturo ? '[NOMBRE DEL NOTARIO]' : null,
            'fechaActa' => $esFuturo ? '[FECHA DEL ACTA]' : null,
        ];
    }

    /**
     * Las constantes del contrato (config/documentos.php) sin los datos de
     * nadie. Solo la ciudad de firma es la real. Los marcadores no llevan «EL
     * ACREEDOR» de corrido: Enfasis lo pondría en negrita dentro del corchete.
     *
     * @return array<string, mixed>
     */
    private static function empresaSinDatos(): array
    {
        $persona = fn (string $quien): array => [
            'nombre' => "[{$quien}: NOMBRES Y APELLIDOS]",
            'dni' => "[{$quien}: N.° DE DNI]",
            'domicilio' => "[{$quien}: DOMICILIO]",
        ];
        $representantes = max(1, count((array) config('documentos.representantes_ejecucion')));

        return [
            'ciudad_firma' => config('documentos.ciudad_firma'),
            'whatsapp_gps' => '[WHATSAPP DEL ÁREA DE GPS]',
            'acreedor' => $persona('ACREEDOR') + [
                'nacionalidad' => '[ACREEDOR: NACIONALIDAD]',
                'estado_civil' => '[ACREEDOR: ESTADO CIVIL]',
            ],
            'apoderada' => $persona('APODERADA') + [
                'estado_civil' => '[APODERADA: ESTADO CIVIL]',
                'partida_poder' => '[APODERADA: PARTIDA DEL PODER]',
            ],
            'usuaria_sigm' => $persona('USUARIA DEL SIGM') + [
                'cargo' => '[USUARIA DEL SIGM: CARGO]',
                'correo' => '[USUARIA DEL SIGM: CORREO]',
                'celular' => '[USUARIA DEL SIGM: CELULAR]',
            ],
            'representantes_ejecucion' => array_map(
                fn (int $n): array => $persona("REPRESENTANTE {$n}"),
                range(1, $representantes),
            ),
        ];
    }
}
