<?php

namespace App\Support\Documentacion;

use App\Services\Documentos\GeneradorDeclaracion;
use App\Services\Documentos\RenderDocumento;
use App\Support\Documentos\Resaltado;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Los modelos de los documentos que acompañan al contrato —Anexo 1, Anexo 2 y
 * las dos declaraciones juradas— para LEER en la Documentación (18/12/2026,
 * Antony: «agrega todos los botones y la documentación de cada uno… no te
 * olvides de las declaraciones juradas, los anexos»). El contrato tiene el
 * suyo: ModeloDeContrato.
 *
 * Como allá, es la misma plantilla y la misma vista previa que usa el botón de
 * la pantalla, armada con un documento de muestra que no es de nadie: donde va
 * un dato del cliente, del préstamo o del vehículo sale su nombre entre
 * corchetes, en rojo. No lee la base de datos y no guarda nada. Los datos
 * fijos de la empresa tampoco salen: van entre corchetes, en negro.
 */
final class ModeloDeDocumento
{
    /**
     * Documento (como se escribe en la dirección) => el tipo con el que lo
     * conoce el sistema (RenderDocumento).
     *
     * @var array<string, string>
     */
    public const DOCUMENTOS = [
        'anexo-1' => 'anexo1',
        'anexo-2' => 'anexo2',
        'dj-propiedad' => 'djprop',
        'dj-publicidad' => 'djpubli',
    ];

    /**
     * Importes de relleno del Anexo 1: la plantilla los exige como número. Se
     * arma con ellos y, ya escrito, se cambia lo que cada uno imprimió por su
     * marcador. Son distintos entre sí para no confundirse.
     *
     * @var array<string, array{0: float, 1: string}>
     */
    private const IMPORTES = [
        'monto' => [2.0, 'MONTO DEL PRÉSTAMO'],
        'cuota' => [4.0, 'IMPORTE DE LA CUOTA'],
        'vehiculo1' => [5.0, 'VALOR DEL VEHÍCULO'],
        'vehiculo2' => [6.0, 'VALOR DEL VEHÍCULO 2'],
        'total' => [7.0, 'TOTAL A PAGAR'],
    ];

    private const COMPROBANTE = '[LO QUE DICE EL COMPROBANTE: BANCO, TIPO DE OPERACIÓN, NÚMERO, FECHA, MONTO Y A QUIÉN SE ENVIÓ]';

    /**
     * Los modelos de un documento, en el orden en que se listan.
     *
     * @return array<string, string> variante => nombre
     */
    public static function modelos(string $documento): array
    {
        return match ($documento) {
            'anexo-1' => [
                'un-deudor' => 'Un deudor y un vehículo',
                'con-copropietario' => 'Un deudor, su copropietario y un vehículo',
                'dos-vehiculos' => 'Un deudor y dos vehículos',
                'sin-vehiculo' => 'Sin vehículo',
            ],
            'anexo-2' => [
                'un-comprobante' => 'Un comprobante',
                'dos-comprobantes' => 'Dos comprobantes (el dinero se entregó en dos operaciones)',
            ],
            'dj-propiedad' => self::declaraciones('propiedad'),
            'dj-publicidad' => self::declaraciones('publicidad'),
            default => throw new InvalidArgumentException("La documentación no tiene modelos de «{$documento}»."),
        };
    }

    public static function existe(string $documento, string $variante): bool
    {
        return isset(self::DOCUMENTOS[$documento]) && isset(self::modelos($documento)[$variante]);
    }

    /** El documento completo (HTML) del modelo, listo para mostrarse en el visor. */
    public static function html(string $documento, string $variante): string
    {
        if (! self::existe($documento, $variante)) {
            throw new InvalidArgumentException("La documentación no tiene el modelo «{$variante}» de «{$documento}».");
        }

        $muestra = self::muestra($documento, $variante);
        $html = RenderDocumento::html($muestra, self::DOCUMENTOS[$documento], 'previa');

        foreach (self::marcadores(count($muestra['vehiculos'] ?? [])) as $impreso => $marcador) {
            $html = str_replace((string) Resaltado::dato($impreso, true), (string) Resaltado::dato($marcador, true), $html);
        }

        // Lo que la plantilla escribe sin pasar por el resaltado: el pie del Anexo 1 (dirección y
        // teléfonos de la oficina) y, en el Anexo 2, el lugar de la foto y el texto del comprobante.
        $html = (string) preg_replace('/(<div class="ax-pie">).*?(<\/div>)/s', '$1[DIRECCIÓN Y TELÉFONOS DE LA OFICINA]$2', $html);
        $html = str_replace('La imagen del comprobante se insertará al generar', '[FOTO DEL COMPROBANTE]', $html);
        $html = str_replace(e(self::COMPROBANTE), (string) Resaltado::dato(self::COMPROBANTE, true), $html);
        $html = (string) preg_replace('/<title>.*?<\/title>/s', '<title>Modelo: '.e(self::modelos($documento)[$variante]).'</title>', $html, 1);

        // Lo propio de leerlo en pantalla (en el celular, sin los márgenes del papel).
        return str_replace('</head>', view('documentos.pdf.estilos-modelo')->render().'</head>', $html);
    }

    /**
     * El documento de muestra de un modelo, con la forma del que arma su
     * generador (GeneradorAnexo1, GeneradorAnexo2 o GeneradorDeclaracion).
     *
     * @return array<string, mixed>
     */
    public static function muestra(string $documento, string $variante): array
    {
        return match ($documento) {
            'anexo-1' => self::anexo1($variante),
            'anexo-2' => self::anexo2($variante === 'dos-comprobantes' ? 2 : 1),
            'dj-propiedad' => self::declaracion('djprop', $variante),
            'dj-publicidad' => self::declaracion('djpubli', $variante),
            default => throw new InvalidArgumentException("La documentación no tiene modelos de «{$documento}»."),
        };
    }

    /**
     * Las declaraciones que el área tiene hoy (los cuerpos de declaraciones/v2),
     * con el nombre que les da el listado de la pantalla.
     *
     * @return array<string, string>
     */
    private static function declaraciones(string $cual): array
    {
        $modelos = [];
        foreach (GeneradorDeclaracion::VARIANTES as $variante => $nombre) {
            if (view()->exists("documentos.pdf.declaraciones.v2.{$cual}-{$variante}")) {
                $modelos[$variante] = Str::ucfirst($nombre);
            }
        }

        return $modelos;
    }

    /**
     * Lo que imprimió cada importe de relleno y el marcador que va en su lugar
     * (el Anexo 1 escribe los importes solos o con «S/ » delante). Con dos
     * vehículos, el valor del primero también lleva su número.
     *
     * @return array<string, string>
     */
    private static function marcadores(int $vehiculos): array
    {
        $marcadores = [];
        foreach (self::IMPORTES as $clave => [$valor, $cual]) {
            $cual .= $clave === 'vehiculo1' && $vehiculos > 1 ? ' 1' : '';
            $impreso = number_format($valor, 2, ',', '.');
            $marcadores[$impreso] = "[{$cual}]";
            $marcadores["S/ {$impreso}"] = "S/ [{$cual}]";
        }

        return $marcadores;
    }

    /** @return array<string, mixed> */
    private static function anexo1(string $variante): array
    {
        $personas = $variante === 'con-copropietario' ? [' DEL TITULAR', ' DEL COPROPIETARIO'] : [''];
        $vehiculos = match ($variante) {
            'dos-vehiculos' => [' 1', ' 2'],
            'sin-vehiculo' => [],
            default => [''],
        };

        $clientes = array_map(fn (string $cual): array => [
            'nombre' => "[NOMBRES Y APELLIDOS{$cual}]",
            'documento_tipo' => 'DNI',
            'documento' => "[N.° DE DOCUMENTO{$cual}]",
            'domicilio' => "[DOMICILIO{$cual}]",
            'celular' => "[CELULAR{$cual}]",
            'correo' => "[CORREO ELECTRÓNICO{$cual}]",
        ], $personas);

        $datosVehiculos = [];
        foreach ($vehiculos as $i => $cual) {
            $datosVehiculos[] = [
                'placa' => "[PLACA{$cual}]",
                'marca' => "[MARCA{$cual}]",
                'modelo' => "[MODELO{$cual}]",
                'nro_serie' => "[N.° DE SERIE{$cual}]",
                'valor' => self::IMPORTES['vehiculo'.($i + 1)][0],
            ];
        }

        // Tres filas de muestra: el documento lleva una por cada cuota del préstamo.
        $filas = array_fill(0, 3, ['n' => '[N.°]', 'fecha' => '[FECHA DE VENCIMIENTO]', 'monto' => self::IMPORTES['cuota'][0]]);

        return [
            'marca' => config('documentos.marca'),
            'fecha' => '[FECHA DEL DOCUMENTO]',
            'cliente' => $clientes[0],
            'clientes' => $clientes,
            'vehiculo' => $datosVehiculos[0] ?? null,
            'vehiculos' => $datosVehiculos,
            'credito' => [
                'numero' => 0,
                'correlativo' => '[N.° DEL ANEXO]',
                'moneda' => 'SOLES',
                'monto' => self::IMPORTES['monto'][0],
                'frecuencia' => '',
                'cuotas' => count($filas),
                'cuota' => self::IMPORTES['cuota'][0],
                'plazo' => '[PLAZO]',
                'fecha_inicio' => '[FECHA DEL PRÉSTAMO]',
                'tim' => '[TASA DE INTERÉS MORATORIO]',
            ],
            'cronograma' => ['filas' => $filas, 'total' => self::IMPORTES['total'][0]],
        ];
    }

    /** @return array<string, mixed> */
    private static function anexo2(int $comprobantes): array
    {
        $comprobante = [
            'banco' => '',
            'modalidad' => '',
            'titulo' => '',
            'banco_legal' => '',
            'transcripcion' => self::COMPROBANTE,
            'imagen_path' => null,
        ];

        return [
            'marca' => config('documentos.marca'),
            'fecha' => '[FECHA DEL DOCUMENTO]',
            'cliente' => ['nombre' => '[NOMBRES Y APELLIDOS]', 'documento_tipo' => 'DNI', 'documento' => '[N.° DE DOCUMENTO]'],
            'credito' => ['numero' => 0, 'monto' => 0.0],
        ] + $comprobante + ($comprobantes > 1 ? ['vouchers' => array_fill(0, $comprobantes, $comprobante + ['monto' => null])] : []);
    }

    /**
     * @param  'djprop'|'djpubli'  $tipo
     * @return array<string, mixed>
     */
    private static function declaracion(string $tipo, string $variante): array
    {
        $esEmpresa = $variante === 'empresa';
        $firmantes = $esEmpresa ? 0 : (str_starts_with($variante, 'dos') ? 2 : 1);
        // Lo que sigue a «uno»/«dos» dice los vehículos: '', -futuro, -2-presentes, -2-futuros, -futuro-presente, -2.
        $futuros = match ($esEmpresa ? '' : Str::after($variante, $firmantes === 2 ? 'dos' : 'uno')) {
            '-futuro' => [true],
            '-2-futuros' => [true, true],
            '-futuro-presente' => [true, false],
            '-2-presentes', '-2' => [false, false],
            default => [false],
        };

        $bienes = [];
        foreach ($futuros as $i => $esFuturo) {
            $cual = match (true) {
                count($futuros) === 1 => '',
                $futuros === [true, false] => $esFuturo ? ' DEL BIEN FUTURO' : ' DEL BIEN PRESENTE',
                default => ' '.($i + 1),
            };
            $bienes[] = ['placa' => "[PLACA{$cual}]", 'es_futuro' => $tipo === 'djprop' && $esFuturo];
        }

        $declarantes = [];
        for ($n = 1; $n <= $firmantes; $n++) {
            $cual = $firmantes > 1 ? " {$n}" : '';
            $declarantes[] = [
                'nombre' => "[NOMBRES Y APELLIDOS{$cual}]",
                'documento_tipo' => 'DNI',
                'documento' => "[N.° DE DOCUMENTO{$cual}]",
                'domicilio' => "[DOMICILIO{$cual}]",
            ];
        }

        return [
            'formato' => 2,
            'tipo' => $tipo,
            'variante' => $variante,
            'credito' => ['numero' => 0],
            'contrato' => ['id' => 0, 'version' => 1, 'modelo' => null, 'fecha' => '', 'fecha_texto' => '[FECHA DEL CONTRATO]'],
            'fecha' => '',
            'fecha_de' => '[FECHA DEL DOCUMENTO]',
            'fecha_del' => '[FECHA DEL DOCUMENTO]',
            'ciudad' => mb_strtoupper((string) config('documentos.ciudad_firma')),
            'declarantes' => $declarantes,
            'empresa' => $esEmpresa ? [
                'razon_social' => '[RAZÓN SOCIAL]',
                'ruc' => '[N.° DE RUC]',
                'domicilio' => '[DOMICILIO DE LA EMPRESA]',
                'partida' => '[N.° DE PARTIDA REGISTRAL]',
                'oficina_registral' => '[OFICINA REGISTRAL]',
                'gerente' => [
                    'nombre' => '[NOMBRES Y APELLIDOS DEL GERENTE GENERAL]',
                    'documento_tipo' => 'DNI',
                    'documento' => '[N.° DE DOCUMENTO DEL GERENTE GENERAL]',
                ],
            ] : null,
            'bienes' => $bienes,
            'bien' => $bienes[0],
            // Los datos fijos de la empresa no se muestran; la marca es su nombre comercial, que es público.
            'constantes' => [
                'acreedor' => ['nombre' => '[ACREEDOR: NOMBRES Y APELLIDOS]', 'dni' => '[ACREEDOR: N.° DE DNI]'],
                'publicidad' => [
                    'marca' => (string) config('documentos.publicidad.marca'),
                    'titular' => '[TITULAR DE LA MARCA: RAZÓN SOCIAL]',
                    'ruc' => '[TITULAR DE LA MARCA: N.° DE RUC]',
                ],
            ],
        ];
    }
}
