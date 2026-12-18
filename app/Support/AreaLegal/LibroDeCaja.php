<?php

namespace App\Support\AreaLegal;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lee el Excel con el que el Área Legal llevaba su caja («Leg. Ase. Ingreso Egreso», un libro por
 * año) y lo devuelve como datos: los renglones de cada mes, el arqueo de caja chica, las cuentas por
 * cobrar y los totales que el propio libro trae en su hoja «Balance», para cotejar. Solo lee: no
 * toca la base de datos.
 *
 * Cómo viene el libro:
 *  - Una hoja por mes («Mayo » y «Balance » traen un espacio al final). Cada bloque empieza en una
 *    cabecera doble (la fila con FECHA y DESCRIPCION, y debajo CONST./CANC./Exp./Cod.…) y termina en
 *    su fila «Total».
 *  - Enero–abril: un solo bloque con todo mezclado y una columna BOL. que desplaza OTROS a la U.
 *    El tipo de cada renglón se saca de su descripción.
 *  - Desde mayo: tres bloques —varios, constituciones SIGM y cancelaciones SIGM—. El de
 *    cancelaciones no trae ingreso: su columna O es el egreso SIGM, y a su derecha hay un cuadrito
 *    de utilidad del mes que no es un renglón.
 *  - La columna RR. HH del ingreso no se lee (18/12, Antony: «dejémoslo sin eso»).
 *  - Hay renglones anotados en la hoja de un mes con fecha de otro: el mes del renglón es el de su
 *    hoja (el balance del libro va por hoja) y la fecha se respeta como está escrita.
 */
class LibroDeCaja
{
    private const MESES = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    ];

    /** Columnas del libro (0 = A). */
    private const FECHA = 4;

    private const USUARIO = 5;

    private const PLACA = 6;

    private const DESCRIPCION = 7;

    private const SIGM_CONSTITUCION = 8;

    private const SIGM_CANCELACION = 9;

    private const EXPEDIENTE = 10;

    private const CODIGO = 11;

    private const NOMBRE = 12;

    private const MONTO_PRESTAMO = 13;

    private const INGRESO = 14;

    private const FORMA_PAGO = 15;

    private const EGRESO_SIGM = 17;

    private const EGRESO_NOTARIA = 18;

    /** @var list<array<string, mixed>> */
    private array $renglones = [];

    /** @var list<array{hoja: string, fila: int|string, nota: string}> */
    private array $notas = [];

    /** @var array<int, array{ingreso: float, egreso: float, garantias: float, cancelados: float}> */
    private array $balance = [];

    /** @var array{fecha: ?string, efectivo: float, yape: float, pendiente_entregar: float}|null */
    private ?array $arqueo = null;

    /** @var list<array{responsable: string, descripcion: string, fecha_movimiento: ?string, fecha_pago: ?string, monto: float}> */
    private array $cuentas = [];

    private int $anio;

    public function __construct(string $ruta, ?int $anio = null)
    {
        $lector = IOFactory::createReaderForFile($ruta);
        $lector->setReadDataOnly(true);
        $libro = $lector->load($ruta);

        $hojas = [];
        foreach ($libro->getWorksheetIterator() as $hoja) {
            $clave = self::sinAcentos(mb_strtolower(trim($hoja->getTitle())));
            if (isset(self::MESES[$clave])) {
                $hojas[self::MESES[$clave]] = $hoja;
            }
        }

        $leidas = [];
        foreach ($hojas as $mes => $hoja) {
            $leidas[$mes] = $this->leerHoja($hoja);
        }
        $this->anio = $anio ?? $this->anioMasRepetido($leidas);

        foreach ($leidas as $mes => $filas) {
            $this->leerMes($mes, trim($hojas[$mes]->getTitle()), $filas);
        }
        $this->leerBalance($libro);
        $libro->disconnectWorksheets();
    }

    public function anio(): int
    {
        return $this->anio;
    }

    /**
     * Los renglones del libro, en su orden.
     *
     * @return list<array{mes: int, hoja: string, fila: int, tipo: string, fecha: string, usuario: ?string, placa: ?string, descripcion: string, sigm_constitucion: ?string, sigm_cancelacion: ?string, expediente: ?string, codigo: ?string, cliente_nombre: ?string, monto_prestamo: ?float, ingreso: float, forma_pago: ?string, egreso_sigm: float, egreso_notaria: float, egreso_otros: float}>
     */
    public function renglones(): array
    {
        return $this->renglones;
    }

    /** @return list<array{hoja: string, fila: int|string, nota: string}> */
    public function notas(): array
    {
        return $this->notas;
    }

    /**
     * Lo que la hoja «Balance» del libro dice de cada mes, para cotejar con lo leído.
     *
     * @return array<int, array{ingreso: float, egreso: float, garantias: float, cancelados: float}>
     */
    public function balanceDelLibro(): array
    {
        return $this->balance;
    }

    /** @return array{fecha: ?string, efectivo: float, yape: float, pendiente_entregar: float}|null */
    public function arqueo(): ?array
    {
        return $this->arqueo;
    }

    /** @return list<array{responsable: string, descripcion: string, fecha_movimiento: ?string, fecha_pago: ?string, monto: float}> */
    public function cuentasPorCobrar(): array
    {
        return $this->cuentas;
    }

    /**
     * Las filas con algo escrito de una hoja, columnas A–U, con las fórmulas ya calculadas.
     *
     * @return array<int, list<mixed>>
     */
    private function leerHoja(Worksheet $hoja): array
    {
        $tope = $hoja->getHighestDataRow();
        if ($tope < 1) {
            return [];
        }

        $filas = [];
        foreach ($hoja->rangeToArray("A1:U{$tope}", null, true, false, false) as $indice => $celdas) {
            if (array_filter($celdas, fn (mixed $celda): bool => $celda !== null && trim((string) $celda) !== '') !== []) {
                $filas[$indice + 1] = $celdas;
            }
        }

        return $filas;
    }

    /**
     * @param  array<int, array<int, list<mixed>>>  $leidas
     */
    private function anioMasRepetido(array $leidas): int
    {
        $conteo = [];
        foreach ($leidas as $filas) {
            foreach ($filas as $celdas) {
                $fecha = self::fecha($celdas[self::FECHA] ?? null);
                if ($fecha !== null) {
                    $conteo[$fecha->year] = ($conteo[$fecha->year] ?? 0) + 1;
                }
            }
        }
        arsort($conteo);

        return (int) (array_key_first($conteo) ?? now()->year);
    }

    /**
     * @param  array<int, list<mixed>>  $filas
     */
    private function leerMes(int $mes, string $nombreHoja, array $filas): void
    {
        $bloques = $this->bloques($filas);
        if ($bloques === []) {
            $this->notas[] = ['hoja' => $nombreHoja, 'fila' => '—', 'nota' => 'Hoja sin cabecera reconocible (FECHA y DESCRIPCION): no se leyó nada.'];

            return;
        }
        $unSoloBloque = count($bloques) === 1;

        foreach ($bloques as $bloque) {
            foreach ($filas as $numero => $celdas) {
                if ($numero < $bloque['desde'] || $numero > $bloque['hasta']) {
                    continue;
                }
                $descripcion = self::texto($celdas[self::DESCRIPCION] ?? null);
                $rotulo = self::sinAcentos(mb_strtolower(self::texto($celdas[1] ?? null) ?? ''));
                if (in_array($rotulo, ['total', 'utilidad'], true)) {
                    continue;
                }
                $fecha = self::fecha($celdas[self::FECHA] ?? null);
                if ($fecha === null || $descripcion === null) {
                    if ($descripcion !== null) {
                        $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => "Renglón sin fecha legible («{$descripcion}»): no se cargó."];
                    }

                    continue;
                }

                $soloEgreso = $bloque['solo_egreso'];
                $otros = $bloque['con_bol']
                    ? self::monto($celdas[19] ?? null) + self::monto($celdas[20] ?? null)
                    : self::monto($celdas[19] ?? null);

                $renglon = [
                    'mes' => $mes,
                    'hoja' => $nombreHoja,
                    'fila' => $numero,
                    'tipo' => $unSoloBloque ? self::tipoPorDescripcion($descripcion) : $bloque['tipo'],
                    'fecha' => $fecha->toDateString(),
                    'usuario' => self::texto($celdas[self::USUARIO] ?? null),
                    'placa' => self::placa($celdas[self::PLACA] ?? null),
                    'descripcion' => $descripcion,
                    'sigm_constitucion' => self::texto($celdas[self::SIGM_CONSTITUCION] ?? null),
                    'sigm_cancelacion' => self::texto($celdas[self::SIGM_CANCELACION] ?? null),
                    'expediente' => self::entero($celdas[self::EXPEDIENTE] ?? null),
                    'codigo' => self::entero($celdas[self::CODIGO] ?? null),
                    'cliente_nombre' => self::texto($celdas[self::NOMBRE] ?? null),
                    'monto_prestamo' => self::montoONada($celdas[self::MONTO_PRESTAMO] ?? null),
                    'ingreso' => $soloEgreso ? 0.0 : self::monto($celdas[self::INGRESO] ?? null),
                    'forma_pago' => $soloEgreso ? null : self::formaDePago($celdas[self::FORMA_PAGO] ?? null),
                    'egreso_sigm' => self::monto($celdas[$soloEgreso ? self::INGRESO : self::EGRESO_SIGM] ?? null),
                    'egreso_notaria' => $soloEgreso ? 0.0 : self::monto($celdas[self::EGRESO_NOTARIA] ?? null),
                    'egreso_otros' => $soloEgreso ? 0.0 : $otros,
                ];

                if ($fecha->year !== $this->anio || $fecha->month !== $mes) {
                    $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => "Fecha {$fecha->format('d/m/Y')} fuera del mes de su hoja («{$descripcion}»): se carga en el mes de la hoja, con su fecha tal cual."];
                }
                $this->renglones[] = $renglon;
            }
        }
    }

    /**
     * Los bloques de una hoja: cada cabecera (fila con FECHA y DESCRIPCION) abre uno, que va hasta la
     * cabecera siguiente. Sin INGRESO en la cabecera es el bloque de cancelaciones; de los que sí lo
     * traen, el primero es el de varios y los demás, constituciones.
     *
     * @param  array<int, list<mixed>>  $filas
     * @return list<array{tipo: string, solo_egreso: bool, con_bol: bool, desde: int, hasta: int}>
     */
    private function bloques(array $filas): array
    {
        $cabeceras = [];
        foreach ($filas as $numero => $celdas) {
            $texto = self::sinAcentos(mb_strtoupper(implode(' ', array_map(fn (mixed $c): string => (string) $c, $celdas))));
            if (str_contains($texto, 'FECHA') && str_contains($texto, 'DESCRIPCION')) {
                $debajo = self::sinAcentos(mb_strtoupper(implode(' ', array_map(fn (mixed $c): string => (string) $c, $filas[$numero + 1] ?? []))));
                $cabeceras[] = ['fila' => $numero, 'con_ingreso' => str_contains($texto, 'INGRESO'), 'con_bol' => str_contains($debajo, 'BOL')];
            }
        }

        $bloques = [];
        $conIngreso = 0;
        foreach ($cabeceras as $i => $cabecera) {
            $tipo = 'cancelacion';
            if ($cabecera['con_ingreso']) {
                $tipo = $conIngreso === 0 ? 'varios' : 'constitucion';
                $conIngreso++;
            }
            $bloques[] = [
                'tipo' => $tipo,
                'solo_egreso' => ! $cabecera['con_ingreso'],
                'con_bol' => $cabecera['con_bol'],
                'desde' => $cabecera['fila'] + 2,
                'hasta' => isset($cabeceras[$i + 1]) ? $cabeceras[$i + 1]['fila'] - 1 : PHP_INT_MAX,
            ];
        }

        return $bloques;
    }

    /** En las hojas de un solo bloque (enero–abril) el tipo sale de cómo el área describe el trámite. */
    private static function tipoPorDescripcion(string $descripcion): string
    {
        $texto = self::sinAcentos(mb_strtolower($descripcion));

        return match (true) {
            str_starts_with($texto, 'const') => 'constitucion',
            (bool) preg_match('/^cancelacion\s+(sigm|de\s+gm)\b/', $texto) => 'cancelacion',
            default => 'varios',
        };
    }

    /** Arqueo, cuentas por cobrar y totales por mes de la hoja «Balance». */
    private function leerBalance(Spreadsheet $libro): void
    {
        $hoja = null;
        foreach ($libro->getWorksheetIterator() as $candidata) {
            if (str_starts_with(self::sinAcentos(mb_strtolower(trim($candidata->getTitle()))), 'balance')) {
                $hoja = $candidata;
            }
        }
        if ($hoja === null) {
            return;
        }

        try {
            $filas = $this->leerHoja($hoja);
        } catch (Throwable $e) {
            $this->notas[] = ['hoja' => trim($hoja->getTitle()), 'fila' => '—', 'nota' => 'No se pudo leer la hoja Balance: '.$e->getMessage()];

            return;
        }

        $enCuentas = false;
        foreach ($filas as $celdas) {
            $b = self::texto($celdas[1] ?? null) ?? '';
            $rotulo = self::sinAcentos(mb_strtoupper($b));
            $fechaMes = self::fecha($celdas[2] ?? null);

            if (! $enCuentas && is_numeric($b) && $fechaMes !== null && (int) $b >= 1 && (int) $b <= 12) {
                $this->balance[(int) $b] = [
                    'ingreso' => self::monto($celdas[4] ?? null),
                    'egreso' => self::monto($celdas[6] ?? null),
                    'garantias' => self::monto($celdas[8] ?? null),
                    'cancelados' => self::monto($celdas[9] ?? null),
                ];

                continue;
            }
            if ($rotulo === 'EFECTIVO') {
                $this->arqueo ??= ['fecha' => null, 'efectivo' => 0.0, 'yape' => 0.0, 'pendiente_entregar' => 0.0];
                $this->arqueo['fecha'] = self::fecha($celdas[3] ?? null)?->toDateString();
                $this->arqueo['efectivo'] = self::monto($celdas[4] ?? null);
                if (str_contains(self::sinAcentos(mb_strtoupper((string) ($celdas[8] ?? ''))), 'PENDIENTE')) {
                    $this->arqueo['pendiente_entregar'] = self::monto($celdas[9] ?? null);
                }

                continue;
            }
            if (str_starts_with($rotulo, 'YAPE') && $this->arqueo !== null) {
                $this->arqueo['yape'] = self::monto($celdas[4] ?? null);

                continue;
            }
            if (str_contains(self::sinAcentos(mb_strtoupper((string) ($celdas[2] ?? ''))), 'RESPONSABLE')) {
                $enCuentas = true;

                continue;
            }
            if ($enCuentas) {
                if ($rotulo === 'TOTAL') {
                    $enCuentas = false;

                    continue;
                }
                $descripcion = self::texto($celdas[3] ?? null);
                $monto = self::monto($celdas[7] ?? null);
                if ($descripcion !== null && $monto > 0) {
                    $this->cuentas[] = [
                        'responsable' => self::texto($celdas[2] ?? null) ?? '',
                        'descripcion' => $descripcion,
                        'fecha_movimiento' => self::fecha($celdas[5] ?? null)?->toDateString(),
                        'fecha_pago' => self::fecha($celdas[6] ?? null)?->toDateString(),
                        'monto' => $monto,
                    ];
                }
            }
        }
    }

    private static function texto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        if (is_float($valor) && floor($valor) === $valor) {
            $valor = (int) $valor;
        }
        $texto = trim((string) preg_replace('/\s+/u', ' ', (string) $valor));

        return $texto === '' ? null : $texto;
    }

    /** Expediente y código vienen como número: sin decimales ni espacios. */
    private static function entero(mixed $valor): ?string
    {
        $texto = self::texto($valor);
        if ($texto === null) {
            return null;
        }

        return is_numeric($texto) ? (string) (int) round((float) $texto) : $texto;
    }

    private static function placa(mixed $valor): ?string
    {
        $texto = self::texto($valor);

        return $texto === null ? null : mb_strtoupper($texto);
    }

    private static function monto(mixed $valor): float
    {
        if ($valor === null || $valor === '') {
            return 0.0;
        }
        if (is_numeric($valor)) {
            return round((float) $valor, 2);
        }
        $limpio = str_replace([',', 'S/', ' '], '', (string) $valor);

        return is_numeric($limpio) ? round((float) $limpio, 2) : 0.0;
    }

    private static function montoONada(mixed $valor): ?float
    {
        $monto = self::monto($valor);

        return $monto > 0 ? $monto : null;
    }

    /** «efectivo», «Cta. Bcp» y «Cta. Bcp Pers.» quedan escritos de una sola forma. */
    private static function formaDePago(mixed $valor): ?string
    {
        $texto = self::texto($valor);
        if ($texto === null) {
            return null;
        }
        $clave = self::sinAcentos(mb_strtolower($texto));

        return match (true) {
            str_starts_with($clave, 'efectivo') => 'Efectivo',
            str_starts_with($clave, 'cta') && str_contains($clave, 'pers') => 'Cta. BCP Pers.',
            str_starts_with($clave, 'cta') => 'Cta. BCP',
            default => $texto,
        };
    }

    /** Fecha de una celda: serial de Excel o texto día/mes/año (repara «13/03//2026»). */
    private static function fecha(mixed $valor): ?Carbon
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        if (is_numeric($valor)) {
            $serial = (float) $valor;
            if ($serial < 20000 || $serial > 80000) {
                return null;
            }

            return Carbon::instance(FechaExcel::excelToDateTimeObject($serial))->startOfDay();
        }
        $texto = (string) preg_replace('#/+#', '/', trim((string) $valor));
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $texto, $partes) && checkdate((int) $partes[2], (int) $partes[1], (int) $partes[3])) {
            return Carbon::create((int) $partes[3], (int) $partes[2], (int) $partes[1])->startOfDay();
        }

        return null;
    }

    private static function sinAcentos(string $texto): string
    {
        return strtr($texto, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U']);
    }
}
