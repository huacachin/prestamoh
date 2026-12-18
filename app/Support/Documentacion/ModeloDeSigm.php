<?php

namespace App\Support\Documentacion;

use App\Models\DocumentoCliente;
use App\Models\SigmAviso;
use App\Services\Documentos\GeneradorSigm;
use App\Support\Documentos\ModelosContrato;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Los textos del botón SIGM —el correo previo, el resumen de constitución y
 * el de cancelación— para LEER en la Documentación (18/12/2026, Antony:
 * «agrega el Ver al SIGM también»).
 *
 * Los escribe el mismo generador que usa la pantalla (GeneradorSigm), a partir
 * del contrato de muestra de un modelo (ModeloDeContrato): donde va un dato
 * del cliente, del préstamo o del vehículo sale su nombre entre corchetes, en
 * rojo. No lee la base de datos y no guarda nada. Los datos fijos de la
 * empresa (el acreedor y quien firma el correo) tampoco salen: van entre
 * corchetes, en negro.
 *
 * El texto no cambia con cada modelo de contrato sino con unas pocas cosas
 * (quién firma, GPS, vehículos): cada combinación que el área tiene es un
 * CASO, y se abre con la clave de su primer modelo de contrato.
 */
final class ModeloDeSigm
{
    /** @var array<string, string> el texto, como se escribe en la dirección => su nombre */
    public const TEXTOS = [
        'correo-previo' => 'Correo previo',
        'resumen-de-constitucion' => 'Resumen de constitución',
        'resumen-de-cancelacion' => 'Resumen de cancelación',
    ];

    private const QUIEN_FIRMA = [
        'deudor' => 'Un deudor',
        'deudora' => 'Una deudora',
        'deudores' => 'Dos deudores',
        'empresa' => 'Empresa',
    ];

    private const VEHICULOS = [
        'presente' => 'Uno presente',
        'futuro' => 'Uno futuro',
        '2presentes' => 'Dos presentes',
        '2futuros' => 'Dos futuros',
        'futuro_presente' => 'Uno futuro y uno presente',
    ];

    /** A qué campo del SIGM va cada resumen (lo dice la ventana del botón). */
    private const DESTINO = [
        'resumen-de-constitucion' => 'Texto para «Descripción de cláusula del contrato», en el formulario de constitución del SIGM.',
        'resumen-de-cancelacion' => 'Texto para «Descripción de otros», en el formulario de cancelación del SIGM.',
    ];

    /** Fecha de relleno de la inscripción (el generador la exige como fecha): se cambia por su marcador. */
    private const FECHA_INSCRIPCION = '2000-01-01';

    /** @var array<string, array<string, array{nombre: string, quien: string, garantia: ?string, vehiculos: string, contratos: list<string>}>> los casos ya armados de cada texto */
    private static array $casos = [];

    /**
     * Los casos de un texto, en el orden de la lista de modelos de contrato
     * (por nombre: a, b y c). La clave de cada uno es su primer modelo.
     *
     * @return array<string, array{nombre: string, quien: string, garantia: ?string, vehiculos: string, contratos: list<string>}>
     */
    public static function modelos(string $texto): array
    {
        if (! isset(self::TEXTOS[$texto])) {
            throw new InvalidArgumentException("La documentación no tiene modelos de «{$texto}».");
        }
        if (isset(self::$casos[$texto])) {
            return self::$casos[$texto];
        }

        $casos = [];
        $claveDe = [];
        foreach (ModelosContrato::porNombre() as $clave => $modelo) {
            $ctx = self::contexto($clave);
            if (self::sinModelo($texto, $ctx) !== null) {
                continue;
            }

            // La cancelación solo cambia con quién firma y con cuántos vehículos; los otros dos, además,
            // con el GPS y con que los vehículos sean presentes o futuros.
            $quien = self::QUIEN_FIRMA[$ctx['persona']];
            [$garantia, $vehiculos] = $texto === 'resumen-de-cancelacion'
                ? [null, count($ctx['placas']) === 2 ? 'Dos vehículos' : 'Un vehículo']
                : [$ctx['gps'] ? 'Con GPS' : 'Sin GPS', self::VEHICULOS[$modelo['bienes']]];
            $nombre = implode(', ', array_filter([$quien, $garantia === null ? null : Str::lcfirst($garantia), Str::lower($vehiculos)]));

            $claveDe[$nombre] ??= $clave;
            $casos[$claveDe[$nombre]] ??= ['nombre' => $nombre, 'quien' => $quien, 'garantia' => $garantia, 'vehiculos' => $vehiculos, 'contratos' => []];
            $casos[$claveDe[$nombre]]['contratos'][] = ModelosContrato::codigo($modelo);
        }

        return self::$casos[$texto] = $casos;
    }

    public static function existe(string $texto, string $modelo): bool
    {
        return isset(self::TEXTOS[$texto]) && isset(self::modelos($texto)[$modelo]);
    }

    /** La página (HTML) con el texto de un caso, lista para mostrarse en el visor. */
    public static function html(string $texto, string $modelo): string
    {
        $caso = isset(self::TEXTOS[$texto]) ? (self::modelos($texto)[$modelo] ?? null) : null;
        if ($caso === null) {
            throw new InvalidArgumentException("La documentación no tiene el modelo «{$modelo}» de «{$texto}».");
        }

        $titulo = self::TEXTOS[$texto].' · '.$caso['nombre'];
        $ctx = self::contexto($modelo);
        $marcadores = array_merge(
            [$ctx['fecha'], $ctx['obligacion'], $ctx['montoMaximo'], '[N.° DE FORMULARIO]', '[FOLIO CAUSAL ELECTRÓNICO]', '[FECHA DE INSCRIPCIÓN]'],
            $ctx['valores'], $ctx['placas'], $ctx['nombres'], $ctx['correos'],
        );
        $resaltar = fn (string $html): string => str_replace(
            array_map('e', $marcadores),
            array_map(fn (string $marcador): string => '<span class="variable">'.e($marcador).'</span>', $marcadores),
            $html,
        );

        if ($texto === 'correo-previo') {
            $correo = GeneradorSigm::correo($ctx);

            return view('documentos.sigm.modelo', [
                'titulo' => $titulo,
                'destino' => null,
                'cabecera' => ['Destinatario' => $resaltar(e(implode(', ', $correo['para']))), 'Asunto' => $resaltar(e($correo['asunto']))],
                'cuerpo' => self::sinDatosDeLaEmpresa($resaltar($correo['html'])),
            ])->render();
        }

        $escrito = $texto === 'resumen-de-constitucion'
            ? GeneradorSigm::resumen($ctx)
            : str_replace(
                '01/01/2000',
                '[FECHA DE INSCRIPCIÓN]',
                GeneradorSigm::cancelacion($ctx, (new SigmAviso)->forceFill([
                    'nro_formulario' => '[N.° DE FORMULARIO]',
                    'folio' => '[FOLIO CAUSAL ELECTRÓNICO]',
                    'fecha_presentacion' => self::FECHA_INSCRIPCION,
                ])),
            );

        return view('documentos.sigm.modelo', [
            'titulo' => $titulo,
            'destino' => self::DESTINO[$texto],
            'cabecera' => [],
            'cuerpo' => nl2br($resaltar(e($escrito))),
        ])->render();
    }

    /** Por qué el área no tiene ese texto para ese contrato, o null si lo tiene. */
    private static function sinModelo(string $texto, array $ctx): ?string
    {
        return match ($texto) {
            'correo-previo' => $ctx['sinCorreo'],
            'resumen-de-constitucion' => $ctx['sinResumen'],
            default => $ctx['sinCancelacion'],
        };
    }

    /**
     * Lo que el generador saca del contrato de muestra de un modelo, con el
     * nombre de cada dato en lugar de la fecha y los importes de relleno.
     *
     * @return array<string, mixed>
     */
    private static function contexto(string $clave): array
    {
        $ctx = GeneradorSigm::contextoDe(new DocumentoCliente(['snapshot' => ModeloDeContrato::muestra($clave)]), 0.0);

        $dos = count($ctx['placas']) === 2;
        $importe = fn (string $cual): string => "S/ [{$cual}] ([EN LETRAS] SOLES)";
        $deCual = fn (int $i): string => match (true) {
            ! $dos => '',
            $ctx['bienes'] === 'mixto' => $ctx['futuros'][$i] ? ' DEL BIEN FUTURO' : ' DEL BIEN PRESENTE',
            default => ' '.($i + 1),
        };

        return [
            'fecha' => '[FECHA DEL CONTRATO]',
            'obligacion' => $importe('MONTO DEL PRÉSTAMO'),
            'montoMaximo' => $importe('MONTO MÁXIMO DE LA GARANTÍA'),
            'valores' => array_map(fn (int $i): string => $importe('VALOR DEL VEHÍCULO'.($dos ? ' '.($i + 1) : '')), array_keys($ctx['valores'])),
            'placas' => array_map(fn (int $i): string => '[PLACA'.$deCual($i).']', array_keys($ctx['placas'])),
            'correos' => ['[CORREO ELECTRÓNICO DEL CLIENTE]'],
        ] + $ctx;
    }

    /**
     * El correo lleva el nombre del acreedor y la firma de la usuaria del
     * SIGM: en el modelo va qué dato es, no el dato.
     */
    private static function sinDatosDeLaEmpresa(string $html): string
    {
        $ocultos = [
            '[ACREEDOR: NOMBRES Y APELLIDOS]' => config('documentos.acreedor.nombre'),
            '[USUARIA DEL SIGM: NOMBRES Y APELLIDOS]' => config('documentos.usuaria_sigm.nombre'),
            '[USUARIA DEL SIGM: CARGO]' => config('documentos.usuaria_sigm.cargo'),
            '[USUARIA DEL SIGM: N.° DE DNI]' => config('documentos.usuaria_sigm.dni'),
            '[USUARIA DEL SIGM: CORREO]' => config('documentos.usuaria_sigm.correo'),
            '[USUARIA DEL SIGM: CELULAR]' => config('documentos.usuaria_sigm.celular'),
        ];

        foreach ($ocultos as $marcador => $dato) {
            if (filled($dato)) {
                $html = (string) preg_replace('/'.preg_quote(e((string) $dato), '/').'/iu', $marcador, $html);
            }
        }

        return $html;
    }
}
