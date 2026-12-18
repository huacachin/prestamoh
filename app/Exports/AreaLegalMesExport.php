<?php

namespace App\Exports;

use App\Models\AreaLegalMovimiento;
use Carbon\Carbon;
use Illuminate\Support\Collection;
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
 * Excel de un mes de la caja del Área Legal, con la forma de la hoja mensual que el área llevaba a
 * mano: tres bloques —varios, constituciones SIGM y cancelaciones SIGM—, cada uno con su total, y al
 * final la utilidad del mes (lo cobrado menos lo gastado). Los montos van como números.
 */
class AreaLegalMesExport implements FromArray, ShouldAutoSize, WithEvents, WithTitle
{
    private const ULTIMA = 'P';

    private const BLOQUES = [
        'varios' => 'VARIOS',
        'constitucion' => 'CONSTITUCIONES SIGM',
        'cancelacion' => 'CANCELACIONES SIGM',
    ];

    private const CABECERA = [
        'N°', 'Fecha', 'Usuario', 'Placa', 'Descripción', 'Form. constitución', 'Form. cancelación', 'Exp.', 'Cód.',
        'Nombre', 'Préstamo S/', 'Ingreso S/', 'Forma de pago', 'Egreso SIGM', 'Notaría', 'Otros',
    ];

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
        $renglones = AreaLegalMovimiento::query()->delMes($this->anio, $this->mes)->enOrden()->get()->groupBy('tipo');
        $hoja = [['BALANCE DEL ÁREA LEGAL - MES DE '.mb_strtoupper($this->nombreDelMes()).' '.$this->anio], []];
        $ingresos = 0.0;
        $egresos = 0.0;

        foreach (self::BLOQUES as $tipo => $titulo) {
            /** @var Collection<int, AreaLegalMovimiento> $delBloque */
            $delBloque = $renglones->get($tipo, collect());

            $hoja[] = [$titulo];
            $this->filas['titulos'][] = count($hoja);
            $hoja[] = self::CABECERA;
            $this->filas['cabeceras'][] = count($hoja);

            $desde = count($hoja) + 1;
            foreach ($delBloque->values() as $indice => $renglon) {
                $hoja[] = [
                    $indice + 1,
                    FechaExcel::PHPToExcel($renglon->fecha->copy()->startOfDay()),
                    $renglon->usuario,
                    $renglon->placa,
                    $renglon->descripcion,
                    $renglon->sigm_constitucion,
                    $renglon->sigm_cancelacion,
                    $renglon->expediente,
                    $renglon->codigo,
                    $renglon->cliente_nombre,
                    $renglon->monto_prestamo !== null ? (float) $renglon->monto_prestamo : null,
                    (float) $renglon->ingreso > 0 ? (float) $renglon->ingreso : null,
                    $renglon->forma_pago,
                    (float) $renglon->egreso_sigm > 0 ? (float) $renglon->egreso_sigm : null,
                    (float) $renglon->egreso_notaria > 0 ? (float) $renglon->egreso_notaria : null,
                    (float) $renglon->egreso_otros > 0 ? (float) $renglon->egreso_otros : null,
                ];
            }
            if ($delBloque->isNotEmpty()) {
                $this->filas['datos'][] = [$desde, count($hoja)];
            }

            $egresoDelBloque = (float) $delBloque->sum('egreso_sigm') + (float) $delBloque->sum('egreso_notaria') + (float) $delBloque->sum('egreso_otros');
            $hoja[] = [
                'Total', null, null, null, null, null, null, null, null, null,
                (float) $delBloque->sum('monto_prestamo'), (float) $delBloque->sum('ingreso'), null,
                (float) $delBloque->sum('egreso_sigm'), (float) $delBloque->sum('egreso_notaria'), (float) $delBloque->sum('egreso_otros'),
            ];
            $this->filas['totales'][] = count($hoja);
            $hoja[] = [];

            $ingresos += (float) $delBloque->sum('ingreso');
            $egresos += $egresoDelBloque;
        }

        $hoja[] = ['UTILIDAD DE '.mb_strtoupper($this->nombreDelMes())];
        $this->filas['titulos'][] = count($hoja);
        $hoja[] = ['Total ingreso', null, null, null, null, null, null, null, null, null, null, round($ingresos, 2)];
        $hoja[] = ['Total egreso', null, null, null, null, null, null, null, null, null, null, round($egresos, 2)];
        $hoja[] = ['Utilidad', null, null, null, null, null, null, null, null, null, null, round($ingresos - $egresos, 2)];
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
                foreach (['K', 'L', 'N', 'O', 'P'] as $columna) {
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
