<?php

namespace App\Support\CajaGps;

use App\Support\Excel\LeeCeldas;
use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Lee el Excel con el que se llevaba la caja del GPS («GPS. Ingreso Egreso», un libro por año) y lo
 * devuelve como datos: los renglones de cada mes, los equipos del control de recargas con lo
 * recargado por mes, el arqueo de caja chica con sus entregas de efectivo, las cuentas por cobrar y
 * los totales que el propio libro trae en su hoja «Balance», para cotejar. Solo lee: no toca la
 * base de datos.
 *
 * Cómo viene el libro:
 *  - Una hoja por mes («BALANCE DE GPS RUHAVIK - MES DE …»), de un solo bloque. Cada hoja ARRASTRA
 *    los equipos de los meses anteriores (filas sin montos, solo con sus marcas de recarga): esas
 *    filas no son renglones del mes y se saltan. Un renglón es la fila que trae ingreso (columna Gps)
 *    o egreso (Ruhavik, Penalidad).
 *  - En un servicio, la columna PLACA trae la placa y DESCRIPCION el servicio («Recarga», «Equipo y
 *    Recarga»…). En un movimiento suelto (un gasto, una devolución) no hay servicio ni cliente: la
 *    descripción va escrita en la columna de la placa. Si hay placa y falta el servicio, el renglón
 *    se carga igual, con una descripción que lo dice.
 *  - Cuando un cliente trae varios vehículos, la fecha, el usuario y el cliente van en celdas
 *    combinadas: las filas de abajo vienen sin esos datos y se toman del renglón de arriba.
 *  - Hay renglones anotados en la hoja de un mes con fecha de otro: el mes del renglón es el de su
 *    hoja (el balance del libro va por hoja) y la fecha se respeta como está escrita.
 *  - Las columnas de recarga de las hojas mensuales no se leen: el egreso por recargas del libro
 *    sale de la hoja «Recarga» (listas quincenal y fin de mes) y de la hoja «Semanal».
 *  - En esas listas, el equipo sin N° ya no se recarga (dado de baja) y el que trae «-» como
 *    expediente no entra en la suma del libro: sus recargas no se pagan de esta caja.
 *  - Una placa puede estar en dos listas si cambió de modalidad: cada fila es un equipo con sus
 *    propias recargas. La de la lista semanal se da de baja si la placa sigue activa en otra lista.
 */
class LibroDeCajaGps
{
    use LeeCeldas;

    private const MESES = [
        'enero' => 1, 'febrero' => 2, 'marzo' => 3, 'abril' => 4, 'mayo' => 5, 'junio' => 6, 'julio' => 7,
        'agosto' => 8, 'septiembre' => 9, 'setiembre' => 9, 'octubre' => 10, 'noviembre' => 11, 'diciembre' => 12,
    ];

    /** Columnas de las hojas mensuales (0 = A). */
    private const FECHA = 4;

    private const USUARIO = 5;

    private const PLACA = 6;

    private const DESCRIPCION = 7;

    private const EXPEDIENTE = 8;

    private const CODIGO = 9;

    private const NOMBRE = 10;

    private const MONTO_PRESTAMO = 11;

    private const INGRESO = 12;

    private const FORMA_PAGO = 13;

    private const EGRESO_RUHAVIK = 14;

    private const EGRESO_PENALIDAD = 15;

    /** Descripción de un renglón al que en el libro no le escribieron el servicio. */
    public const SIN_DETALLE = '(sin detalle en el Excel)';

    /** @var list<array<string, mixed>> */
    private array $renglones = [];

    /** @var list<array<string, mixed>> */
    private array $equipos = [];

    /** @var list<array{hoja: string, fila: int|string, nota: string}> */
    private array $notas = [];

    /** @var array<int, array{ingreso: float, ruhavik: float, recarga: float}> */
    private array $balance = [];

    /** @var array{fecha: ?string, efectivo: float, yape: float}|null */
    private ?array $arqueo = null;

    /** @var list<array{fecha: ?string, entregado_a: ?string, monto: float}> */
    private array $entregas = [];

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
        ksort($hojas);

        $leidas = [];
        foreach ($hojas as $mes => $hoja) {
            $leidas[$mes] = $this->leerHoja($hoja, 'P');
        }
        $this->anio = $anio ?? $this->anioMasRepetido($leidas);

        foreach ($leidas as $mes => $filas) {
            $this->leerMes($mes, trim($hojas[$mes]->getTitle()), $filas);
        }
        $this->leerRecargas($libro);
        $this->leerSemanal($libro);
        $this->darDeBajaLosSemanalesQueCambiaronDeLista();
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
     * @return list<array{mes: int, hoja: string, fila: int, fecha: string, usuario: ?string, placa: ?string, descripcion: string, expediente: ?string, codigo: ?string, cliente_nombre: ?string, monto_prestamo: ?float, ingreso: float, forma_pago: ?string, egreso_ruhavik: float, egreso_penalidad: float}>
     */
    public function renglones(): array
    {
        return $this->renglones;
    }

    /**
     * Los equipos del control de recargas, con lo recargado en cada mes (mes => monto).
     *
     * @return list<array{hoja: string, fila: int, modalidad: string, placa: string, expediente: ?string, fecha_instalacion: ?string, operador: ?string, numero: ?string, activo: bool, cuenta_en_caja: bool, recargas: array<int, float>}>
     */
    public function equipos(): array
    {
        return $this->equipos;
    }

    /** @return list<array{hoja: string, fila: int|string, nota: string}> */
    public function notas(): array
    {
        return $this->notas;
    }

    /**
     * Lo que la hoja «Balance» del libro dice de cada mes, para cotejar con lo leído.
     *
     * @return array<int, array{ingreso: float, ruhavik: float, recarga: float}>
     */
    public function balanceDelLibro(): array
    {
        return $this->balance;
    }

    /** @return array{fecha: ?string, efectivo: float, yape: float}|null */
    public function arqueo(): ?array
    {
        return $this->arqueo;
    }

    /** @return list<array{fecha: ?string, entregado_a: ?string, monto: float}> */
    public function entregas(): array
    {
        return $this->entregas;
    }

    /** @return list<array{responsable: string, descripcion: string, fecha_movimiento: ?string, fecha_pago: ?string, monto: float}> */
    public function cuentasPorCobrar(): array
    {
        return $this->cuentas;
    }

    /**
     * Las filas con algo escrito de una hoja, desde la columna A hasta la indicada, con las fórmulas
     * ya calculadas.
     *
     * @return array<int, list<mixed>>
     */
    private function leerHoja(Worksheet $hoja, string $hastaColumna): array
    {
        $tope = $hoja->getHighestDataRow();
        if ($tope < 1) {
            return [];
        }

        $filas = [];
        foreach ($hoja->rangeToArray("A1:{$hastaColumna}{$tope}", null, true, false, false) as $indice => $celdas) {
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
        $cabecera = null;
        foreach ($filas as $numero => $celdas) {
            $texto = self::sinAcentos(mb_strtoupper(implode(' ', array_map(fn (mixed $c): string => (string) $c, $celdas))));
            if (str_contains($texto, 'FECHA') && (str_contains($texto, 'DESCRIPCION') || str_contains($texto, 'DETALLE'))) {
                $cabecera = $numero;
                break;
            }
        }
        if ($cabecera === null) {
            $this->notas[] = ['hoja' => $nombreHoja, 'fila' => '—', 'nota' => 'Hoja sin cabecera reconocible (FECHA y DESCRIPCION): no se leyó nada.'];

            return;
        }

        $anterior = null;
        foreach ($filas as $numero => $celdas) {
            // La cabecera ocupa tres filas: la de FECHA, la de Exp./Cod. y la de S/ con los meses.
            if ($numero <= $cabecera + 2) {
                continue;
            }
            $rotulo = self::sinAcentos(mb_strtolower(self::texto($celdas[1] ?? null) ?? ''));
            if ($rotulo === 'total') {
                break;
            }

            $ingreso = self::monto($celdas[self::INGRESO] ?? null);
            $ruhavik = self::monto($celdas[self::EGRESO_RUHAVIK] ?? null);
            $penalidad = self::monto($celdas[self::EGRESO_PENALIDAD] ?? null);
            if ($ingreso <= 0 && $ruhavik <= 0 && $penalidad <= 0) {
                continue;
            }

            $enPlaca = self::texto($celdas[self::PLACA] ?? null);
            $servicio = self::texto($celdas[self::DESCRIPCION] ?? null);
            $fecha = self::fecha($celdas[self::FECHA] ?? null);
            // Sin servicio escrito, lo que hay en la columna de la placa es una placa (el área no anotó
            // el servicio) o es la descripción de un movimiento suelto: un gasto o una devolución.
            $esSuelto = $servicio === null && ! self::pareceUnaPlaca($enPlaca);

            $renglon = [
                'mes' => $mes,
                'hoja' => $nombreHoja,
                'fila' => $numero,
                'fecha' => $fecha?->toDateString(),
                'usuario' => self::texto($celdas[self::USUARIO] ?? null),
                'placa' => $esSuelto ? null : self::placa($enPlaca),
                'descripcion' => $esSuelto ? $enPlaca : $servicio,
                'expediente' => self::entero($celdas[self::EXPEDIENTE] ?? null),
                'codigo' => self::entero($celdas[self::CODIGO] ?? null),
                'cliente_nombre' => self::texto($celdas[self::NOMBRE] ?? null),
                'monto_prestamo' => self::montoONada($celdas[self::MONTO_PRESTAMO] ?? null),
                'ingreso' => $ingreso,
                'forma_pago' => self::formaDePago($celdas[self::FORMA_PAGO] ?? null),
                'egreso_ruhavik' => $ruhavik,
                'egreso_penalidad' => $penalidad,
            ];

            // Una nota escrita a lo ancho de las celdas del cliente («Vehículo de la empresa») cae
            // en la columna del expediente: no es un expediente, va donde se lee, en el nombre.
            if ($renglon['expediente'] !== null && ! ctype_digit($renglon['expediente']) && $renglon['cliente_nombre'] === null) {
                $renglon['cliente_nombre'] = $renglon['expediente'];
                $renglon['expediente'] = null;
            }

            // Fila de abajo de unas celdas combinadas (otro vehículo del mismo cliente): le faltan la
            // fecha y el cliente, que están escritos una sola vez, en el renglón de arriba.
            if ($renglon['fecha'] === null && ! $esSuelto && $anterior !== null) {
                foreach (['fecha', 'usuario', 'expediente', 'codigo', 'cliente_nombre', 'descripcion'] as $campo) {
                    $renglon[$campo] ??= $anterior[$campo];
                }
                $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => 'Renglón sin fecha (celdas combinadas con el de arriba): toma la fecha y el cliente del renglón anterior.'];
            }

            if ($renglon['fecha'] === null || ($renglon['descripcion'] === null && $esSuelto)) {
                $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => 'Renglón con monto y sin '.($renglon['fecha'] === null ? 'fecha' : 'descripción').' legible: no se cargó.'];

                continue;
            }
            if ($renglon['descripcion'] === null) {
                $renglon['descripcion'] = self::SIN_DETALLE;
                $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => 'Renglón con placa y sin el servicio escrito: se carga con «'.self::SIN_DETALLE.'» como descripción.'];
            }

            $escrita = Carbon::parse($renglon['fecha']);
            if ($escrita->year !== $this->anio || $escrita->month !== $mes) {
                $this->notas[] = ['hoja' => $nombreHoja, 'fila' => $numero, 'nota' => "Fecha {$escrita->format('d/m/Y')} fuera del mes de su hoja: se carga en el mes de la hoja, con su fecha tal cual."];
            }

            $this->renglones[] = $renglon;
            if (! $esSuelto) {
                $anterior = $renglon;
            }
        }
    }

    /**
     * La hoja «Recarga»: una lista de equipos por modalidad («RECARGA QUINCENAL», «RECARGA FIN DE
     * MES»), cada una con su título, su cabecera (N°, Exp., Placa, F. Instalación, SIM, Número y los
     * doce meses) y su fila TOTAL.
     */
    private function leerRecargas(Spreadsheet $libro): void
    {
        $hoja = $this->hojaLlamada($libro, 'recarga');
        if ($hoja === null) {
            $this->notas[] = ['hoja' => 'Recarga', 'fila' => '—', 'nota' => 'El libro no trae la hoja «Recarga»: no se cargó el control de recargas.'];

            return;
        }

        $modalidad = null;
        $enLista = false;
        foreach ($this->leerHoja($hoja, 'S') as $numero => $celdas) {
            $titulo = self::sinAcentos(mb_strtoupper(self::texto($celdas[1] ?? null) ?? ''));
            if (str_contains($titulo, 'RECARGA DE SIM')) {
                $modalidad = str_contains($titulo, 'FIN') ? 'fin_de_mes' : 'quincenal';
                $enLista = false;

                continue;
            }
            $enC = self::sinAcentos(mb_strtoupper(self::texto($celdas[2] ?? null) ?? ''));
            if ($enC === 'EXP.' || $enC === 'EXP') {
                $enLista = $modalidad !== null;

                continue;
            }
            if ($enC === 'TOTAL') {
                $enLista = false;

                continue;
            }
            $placa = self::placa($celdas[3] ?? null);
            if (! $enLista || $placa === null) {
                continue;
            }

            $recargas = [];
            for ($mes = 1; $mes <= 12; $mes++) {
                $monto = self::monto($celdas[6 + $mes] ?? null);
                if ($monto > 0) {
                    $recargas[$mes] = $monto;
                }
            }
            $this->agregarEquipo('Recarga', $numero, $modalidad, $placa, $celdas[2] ?? null, $celdas[4] ?? null, $celdas[5] ?? null, $celdas[6] ?? null, self::texto($celdas[1] ?? null) !== null, $recargas);
        }
    }

    /**
     * La hoja «Semanal» («CONTROL DE RECARGAS SEMANALES»): equipos que se recargan por semana. Cada
     * mes ocupa varias columnas (sus semanas); lo recargado en el mes es la suma de ellas.
     */
    private function leerSemanal(Spreadsheet $libro): void
    {
        $hoja = $this->hojaLlamada($libro, 'semanal');
        if ($hoja === null) {
            return;
        }

        $columnasDelMes = [];
        $enLista = false;
        foreach ($this->leerHoja($hoja, 'AZ') as $numero => $celdas) {
            $enE = self::sinAcentos(mb_strtoupper(self::texto($celdas[4] ?? null) ?? ''));
            $enB = self::sinAcentos(mb_strtoupper(self::texto($celdas[1] ?? null) ?? ''));

            if (! $enLista && ($enE === 'EXP.' || $enE === 'EXP')) {
                // Cada mes empieza en la columna donde está su nombre y llega hasta el siguiente.
                $inicios = [];
                foreach ($celdas as $columna => $valor) {
                    $mes = self::MESES[self::sinAcentos(mb_strtolower(self::texto($valor) ?? ''))] ?? null;
                    if ($columna >= 9 && $mes !== null) {
                        $inicios[$columna] = $mes;
                    }
                }
                ksort($inicios);
                $columnas = array_keys($inicios);
                foreach ($columnas as $i => $columna) {
                    $columnasDelMes[$inicios[$columna]] = range($columna, ($columnas[$i + 1] ?? count($celdas)) - 1);
                }
                $enLista = true;

                continue;
            }
            if ($enB === 'TOTAL') {
                break;
            }
            $placa = self::placa($celdas[5] ?? null);
            if (! $enLista || $placa === null || self::sinAcentos(mb_strtoupper($placa)) === 'PLACA') {
                continue;
            }

            $recargas = [];
            foreach ($columnasDelMes as $mes => $columnas) {
                $monto = round(array_sum(array_map(fn (int $columna): float => self::monto($celdas[$columna] ?? null), $columnas)), 2);
                if ($monto > 0) {
                    $recargas[$mes] = $monto;
                }
            }
            $this->agregarEquipo('Semanal', $numero, 'semanal', $placa, $celdas[4] ?? null, $celdas[6] ?? null, $celdas[7] ?? null, $celdas[8] ?? null, self::texto($celdas[1] ?? null) !== null, $recargas);
        }
    }

    /**
     * Un equipo de la lista semanal que también está, activo, en la quincenal o en la de fin de mes
     * dejó de recargarse por semana y pasó a esa otra lista: su fila semanal queda como historia
     * (con sus recargas) y ya no como equipo por recargar.
     */
    private function darDeBajaLosSemanalesQueCambiaronDeLista(): void
    {
        $enOtraLista = [];
        foreach ($this->equipos as $equipo) {
            if ($equipo['modalidad'] !== 'semanal' && $equipo['activo']) {
                $enOtraLista[$equipo['placa']] = true;
            }
        }

        foreach ($this->equipos as $indice => $equipo) {
            if ($equipo['modalidad'] === 'semanal' && $equipo['activo'] && isset($enOtraLista[$equipo['placa']])) {
                $this->equipos[$indice]['activo'] = false;
                $this->notas[] = ['hoja' => $equipo['hoja'], 'fila' => $equipo['fila'], 'nota' => "Equipo {$equipo['placa']} de la lista semanal: sigue activo en otra lista, así que su fila semanal se carga dada de baja (con sus recargas)."];
            }
        }
    }

    /**
     * @param  array<int, float>  $recargas
     */
    private function agregarEquipo(string $hoja, int $fila, string $modalidad, string $placa, mixed $expediente, mixed $instalacion, mixed $operador, mixed $numero, bool $conNumeroDeLista, array $recargas): void
    {
        $expedienteEscrito = self::texto($expediente);
        // «-» en el expediente: no es de un cliente y el libro no lo suma; sus recargas no salen de esta caja.
        $ajeno = $expedienteEscrito !== null && preg_match('/^[-–—]+$/u', $expedienteEscrito) === 1;
        if ($ajeno) {
            $this->notas[] = ['hoja' => $hoja, 'fila' => $fila, 'nota' => "Equipo {$placa} con «-» como expediente: se carga con sus recargas, pero no cuentan en el egreso (el libro tampoco las suma)."];
        }

        $this->equipos[] = [
            'hoja' => $hoja,
            'fila' => $fila,
            'modalidad' => $modalidad,
            'placa' => $placa,
            'expediente' => $ajeno ? null : self::entero($expediente),
            'fecha_instalacion' => self::fecha($instalacion)?->toDateString(),
            'operador' => self::texto($operador) === null ? null : mb_strtoupper((string) self::texto($operador)),
            'numero' => self::texto($numero),
            'activo' => $conNumeroDeLista,
            'cuenta_en_caja' => ! $ajeno,
            'recargas' => $recargas,
        ];
    }

    /**
     * La hoja «Balance»: por mes, ingreso y egreso (Ruhavik y Recarga); debajo, el arqueo (efectivo y
     * Yape), las entregas de efectivo y la lista de cuentas por cobrar.
     */
    private function leerBalance(Spreadsheet $libro): void
    {
        $hoja = $this->hojaLlamada($libro, 'balance');
        if ($hoja === null) {
            return;
        }

        try {
            $filas = $this->leerHoja($hoja, 'J');
        } catch (Throwable $e) {
            $this->notas[] = ['hoja' => 'Balance', 'fila' => '—', 'nota' => 'No se pudo leer la hoja Balance: '.$e->getMessage()];

            return;
        }

        $enCuentas = false;
        $entregadoA = null;
        foreach ($filas as $celdas) {
            $b = self::texto($celdas[1] ?? null) ?? '';
            $rotulo = self::sinAcentos(mb_strtoupper($b));

            if (! $enCuentas && is_numeric($b) && (int) $b >= 1 && (int) $b <= 12 && self::fecha($celdas[2] ?? null) !== null) {
                $this->balance[(int) $b] = [
                    'ingreso' => self::monto($celdas[4] ?? null),
                    'ruhavik' => self::monto($celdas[6] ?? null),
                    'recarga' => self::monto($celdas[7] ?? null),
                ];

                continue;
            }
            if ($rotulo === 'EFECTIVO') {
                $this->arqueo ??= ['fecha' => null, 'efectivo' => 0.0, 'yape' => 0.0];
                $this->arqueo['fecha'] = self::fecha($celdas[3] ?? null)?->toDateString();
                $this->arqueo['efectivo'] = self::monto($celdas[4] ?? null);
                $entregadoA = null;

                continue;
            }
            if (str_starts_with($rotulo, 'YAPE') && $this->arqueo !== null) {
                $this->arqueo['yape'] = self::monto($celdas[4] ?? null);

                continue;
            }
            if (str_starts_with($rotulo, 'ENTREGA DE EFECTIVO')) {
                $quien = trim(mb_substr($b, mb_strlen('ENTREGA DE EFECTIVO')));
                $entregadoA = $quien === '' ? null : mb_convert_case(mb_strtolower($quien), MB_CASE_TITLE);
                $this->agregarEntrega($entregadoA, $celdas);

                continue;
            }
            // Las entregas siguientes van debajo, sin rótulo (la celda del rótulo está combinada).
            if ($entregadoA !== null && $b === '' && ! $enCuentas) {
                $this->agregarEntrega($entregadoA, $celdas);

                continue;
            }
            if ($b !== '') {
                $entregadoA = null;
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
                $monto = self::monto($celdas[8] ?? null);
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

    /**
     * @param  list<mixed>  $celdas
     */
    private function agregarEntrega(?string $entregadoA, array $celdas): void
    {
        $monto = self::monto($celdas[4] ?? null);
        if ($monto > 0) {
            $this->entregas[] = [
                'fecha' => self::fecha($celdas[3] ?? null)?->toDateString(),
                'entregado_a' => $entregadoA,
                'monto' => $monto,
            ];
        }
    }

    /** Una placa va de corrido y trae algún número; una descripción son palabras. */
    private static function pareceUnaPlaca(?string $texto): bool
    {
        return $texto !== null && preg_match('/^(?=.*\d)[A-Za-z0-9-]{5,8}$/', $texto) === 1;
    }

    /** La hoja cuyo nombre empieza así (los nombres del libro traen espacios de más al final). */
    private function hojaLlamada(Spreadsheet $libro, string $nombre): ?Worksheet
    {
        foreach ($libro->getWorksheetIterator() as $hoja) {
            if (str_starts_with(self::sinAcentos(mb_strtolower(trim($hoja->getTitle()))), $nombre)) {
                return $hoja;
            }
        }

        return null;
    }
}
