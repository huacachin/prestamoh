<?php

namespace App\Exports;

use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Excel de un mes de la caja del GPS, con la forma de la hoja mensual que se llevaba a mano: los
 * renglones del mes (lo cobrado y los egresos Ruhavik y Penalidad) con su total, las recargas de SIM
 * del mes equipo por equipo y, al final, la utilidad (lo cobrado menos lo gastado). Los montos van
 * como números.
 */
class CajaGpsMesExport implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    private const ULTIMA = 'M';

    private const CABECERA = [
        'N°', 'Fecha', 'Usuario', 'Placa', 'Descripción', 'Exp.', 'Cód.', 'Nombre', 'Préstamo S/',
        'Ingreso S/', 'Forma de pago', 'Ruhavik S/', 'Penalidad S/',
    ];

    private const CABECERA_RECARGAS = ['N°', 'F. instalación', 'Lista', 'Placa', 'SIM', 'Exp.', 'Número', null, null, 'Recarga S/'];

    /** @var array{titulos: list<int>, cabeceras: list<int>, totales: list<int>, datos: list<array{0: int, 1: int}>} */
    private array $filas = ['titulos' => [], 'cabeceras' => [], 'totales' => [], 'datos' => []];

    public function __construct(private readonly int $anio, private readonly int $mes) {}

    public function title(): string
    {
        return ucfirst($this->nombreDelMes());
    }

    /** @return list<list<mixed>> */
    public function array(): array
    {
        $renglones = CajaGpsMovimiento::query()->delMes($this->anio, $this->mes)->enOrden()->get();
        $periodo = Carbon::create($this->anio, $this->mes, 1)->toDateString();
        $equipos = CajaGpsEquipo::query()->where('cuenta_en_caja', true)
            ->whereHas('recargas', fn (Builder $recarga) => $recarga->whereDate('periodo', $periodo))
            ->withSum(['recargas as recargado' => fn (Builder $recarga) => $recarga->whereDate('periodo', $periodo)], 'monto')
            ->enOrden()->get();

        $hoja = [['BALANCE DE GPS - MES DE '.mb_strtoupper($this->nombreDelMes()).' '.$this->anio], []];

        $hoja[] = ['INGRESOS Y EGRESOS'];
        $this->filas['titulos'][] = count($hoja);
        $hoja[] = self::CABECERA;
        $this->filas['cabeceras'][] = count($hoja);
        $desde = count($hoja) + 1;
        foreach ($renglones->values() as $indice => $renglon) {
            $hoja[] = [
                $indice + 1,
                FechaExcel::PHPToExcel($renglon->fecha->copy()->startOfDay()),
                $renglon->usuario,
                $renglon->placa,
                $renglon->descripcion,
                $renglon->expediente,
                $renglon->codigo,
                $renglon->cliente_nombre,
                $renglon->monto_prestamo !== null ? (float) $renglon->monto_prestamo : null,
                (float) $renglon->ingreso > 0 ? (float) $renglon->ingreso : null,
                $renglon->forma_pago,
                (float) $renglon->egreso_ruhavik > 0 ? (float) $renglon->egreso_ruhavik : null,
                (float) $renglon->egreso_penalidad > 0 ? (float) $renglon->egreso_penalidad : null,
            ];
        }
        if ($renglones->isNotEmpty()) {
            $this->filas['datos'][] = [$desde, count($hoja)];
        }
        $ingresos = (float) $renglones->sum('ingreso');
        $ruhavik = (float) $renglones->sum('egreso_ruhavik');
        $penalidad = (float) $renglones->sum('egreso_penalidad');
        $hoja[] = ['Total', null, null, null, null, null, null, null, (float) $renglones->sum('monto_prestamo'), $ingresos, null, $ruhavik, $penalidad];
        $this->filas['totales'][] = count($hoja);
        $hoja[] = [];

        $hoja[] = ['RECARGAS DE SIM'];
        $this->filas['titulos'][] = count($hoja);
        $hoja[] = self::CABECERA_RECARGAS;
        $this->filas['cabeceras'][] = count($hoja);
        $desde = count($hoja) + 1;
        foreach ($equipos->values() as $indice => $equipo) {
            $hoja[] = [
                $indice + 1,
                $equipo->fecha_instalacion !== null ? FechaExcel::PHPToExcel($equipo->fecha_instalacion->copy()->startOfDay()) : null,
                CajaGpsEquipo::MODALIDADES[$equipo->modalidad] ?? $equipo->modalidad,
                $equipo->placa,
                $equipo->operador,
                $equipo->expediente,
                $equipo->numero,
                null,
                null,
                (float) $equipo->recargado,
            ];
        }
        if ($equipos->isNotEmpty()) {
            $this->filas['datos'][] = [$desde, count($hoja)];
        }
        $recargas = (float) $equipos->sum('recargado');
        $hoja[] = ['Total', null, null, null, null, null, null, null, null, $recargas];
        $this->filas['totales'][] = count($hoja);
        $hoja[] = [];

        $egresos = $ruhavik + $penalidad + $recargas;
        $hoja[] = ['UTILIDAD DE '.mb_strtoupper($this->nombreDelMes())];
        $this->filas['titulos'][] = count($hoja);
        $hoja[] = ['Total ingreso', null, null, null, null, null, null, null, null, round($ingresos, 2)];
        $hoja[] = ['Total egreso', null, null, null, null, null, null, null, null, round($egresos, 2)];
        $hoja[] = ['Utilidad', null, null, null, null, null, null, null, null, round($ingresos - $egresos, 2)];
        $this->filas['totales'][] = count($hoja);

        return $hoja;
    }

    /** @return array<class-string, callable> */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $evento): void {
                $hoja = $evento->sheet->getDelegate();
                $ultimaFila = $hoja->getHighestRow();

                $hoja->mergeCells('A1:'.self::ULTIMA.'1');
                $hoja->getStyle('A1')->applyFromArray([
                    'font' => ['bold' => true, 'size' => 14, 'color' => ['rgb' => 'FF0000']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                ]);
                foreach ($this->filas['titulos'] as $fila) {
                    $hoja->getStyle("A{$fila}")->getFont()->setBold(true);
                }
                foreach ($this->filas['cabeceras'] as $fila) {
                    $hoja->getStyle("A{$fila}:".self::ULTIMA.$fila)->applyFromArray([
                        'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '2874A6']],
                    ]);
                }
                foreach ($this->filas['datos'] as [$desde, $hasta]) {
                    $hoja->getStyle("A{$desde}:".self::ULTIMA.$hasta)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_DOTTED);
                    $hoja->getStyle("B{$desde}:B{$hasta}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
                }
                foreach ($this->filas['totales'] as $fila) {
                    $hoja->getStyle("A{$fila}:".self::ULTIMA.$fila)->applyFromArray([
                        'font' => ['bold' => true],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'CEE7FF']],
                    ]);
                }
                foreach (['I', 'J', 'L', 'M'] as $columna) {
                    $hoja->getStyle("{$columna}3:{$columna}{$ultimaFila}")->getNumberFormat()->setFormatCode('#,##0.00');
                }
            },
        ];
    }

    private function nombreDelMes(): string
    {
        return Carbon::create($this->anio, $this->mes, 1)->locale('es')->translatedFormat('F');
    }
}
