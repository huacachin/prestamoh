<?php

namespace App\Livewire\AreaLegal;

use App\Models\AreaLegalArqueo;
use App\Models\AreaLegalCuentaPorCobrar;
use App\Models\AreaLegalMovimiento;
use App\Support\AreaLegal\BalanceDelAnio;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Área Legal · Apertura de Caja (18/12/2026, Antony: «que sea balance»): el balance del año de la
 * caja propia del área, como la hoja «Balance» del Excel que llevaban a mano. Por mes, lo cobrado, lo
 * gastado y la diferencia; debajo, el arqueo de caja chica (efectivo, Yape y cuentas por cobrar
 * contra la utilidad acumulada del año) y la lista de cuentas por cobrar. No lleva saldo inicial.
 */
class Apertura extends Component
{
    /** Año que se mira. Va como texto porque llega de la dirección; se lee con anio(). */
    #[Url(as: 'anio')]
    public string $anio = '';

    public string $arqueoFecha = '';

    public string $efectivo = '';

    public string $yape = '';

    public string $pendienteEntregar = '';

    public string $cuentaResponsable = '';

    public string $cuentaDescripcion = '';

    public string $cuentaFechaMovimiento = '';

    public string $cuentaFechaPago = '';

    public string $cuentaMonto = '';

    public function mount(): void
    {
        $this->anio = (string) $this->anio();
        $this->cargarArqueo();
    }

    public function updatedAnio(): void
    {
        $this->anio = (string) $this->anio();
        $this->cargarArqueo();
        $this->resetErrorBag();
    }

    public function guardarArqueo(): void
    {
        $this->autorizar();
        $this->validate([
            'arqueoFecha' => ['required', 'date_format:Y-m-d'],
            'efectivo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'yape' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'pendienteEntregar' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [], ['arqueoFecha' => 'fecha del arqueo', 'efectivo' => 'efectivo', 'yape' => 'Yape', 'pendienteEntregar' => 'pendiente de entregar']);

        AreaLegalArqueo::updateOrCreate(['anio' => $this->anio()], [
            'fecha' => $this->arqueoFecha,
            'efectivo' => round((float) $this->efectivo, 2),
            'yape' => round((float) $this->yape, 2),
            'pendiente_entregar' => round((float) $this->pendienteEntregar, 2),
            'actualizado_por' => auth()->id(),
        ]);

        $this->cargarArqueo();
        $this->dispatch('successAlert', ['message' => 'Arqueo guardado.']);
    }

    public function agregarCuenta(): void
    {
        $this->autorizar();
        $this->validate([
            'cuentaResponsable' => ['required', 'string', 'max:80'],
            'cuentaDescripcion' => ['required', 'string', 'max:255'],
            'cuentaFechaMovimiento' => ['nullable', 'date_format:Y-m-d'],
            'cuentaFechaPago' => ['nullable', 'date_format:Y-m-d'],
            'cuentaMonto' => ['required', 'numeric', 'gt:0', 'max:99999999'],
        ], [], [
            'cuentaResponsable' => 'responsable', 'cuentaDescripcion' => 'descripción', 'cuentaFechaMovimiento' => 'fecha del movimiento',
            'cuentaFechaPago' => 'fecha de pago', 'cuentaMonto' => 'monto',
        ]);

        AreaLegalCuentaPorCobrar::create([
            'anio' => $this->anio(),
            'responsable' => trim($this->cuentaResponsable),
            'descripcion' => trim($this->cuentaDescripcion),
            'fecha_movimiento' => $this->cuentaFechaMovimiento ?: null,
            'fecha_pago' => $this->cuentaFechaPago ?: null,
            'monto' => round((float) $this->cuentaMonto, 2),
            'registrado_por' => auth()->id(),
        ]);

        $this->reset(['cuentaResponsable', 'cuentaDescripcion', 'cuentaFechaMovimiento', 'cuentaFechaPago', 'cuentaMonto']);
        $this->dispatch('successAlert', ['message' => 'Cuenta por cobrar registrada.']);
    }

    public function eliminarCuenta(int $id): void
    {
        $this->autorizar();
        AreaLegalCuentaPorCobrar::where('anio', $this->anio())->findOrFail($id)->delete();
        $this->dispatch('successAlert', ['message' => 'Cuenta por cobrar eliminada.']);
    }

    public function render(): View
    {
        $anio = $this->anio();
        $balance = BalanceDelAnio::de($anio);
        $cuentas = AreaLegalCuentaPorCobrar::where('anio', $anio)->orderBy('fecha_movimiento')->orderBy('id')->get();
        $arqueo = AreaLegalArqueo::where('anio', $anio)->first();

        $porCobrar = (float) $cuentas->sum('monto');
        $cajaChica = round((float) ($arqueo->efectivo ?? 0) + (float) ($arqueo->yape ?? 0) + $porCobrar, 2);

        $conDatos = AreaLegalMovimiento::query()->selectRaw('DISTINCT YEAR(periodo) AS anio')->pluck('anio')->map(fn ($valor): int => (int) $valor)->all();
        $anios = array_values(array_unique([...$conDatos, (int) now()->year, $anio]));
        rsort($anios);

        return view('livewire.area-legal.apertura', [
            'anioVisto' => $anio,
            'anios' => $anios,
            'meses' => $balance['meses'],
            'totales' => $balance['totales'],
            'arqueo' => $arqueo,
            'cuentas' => $cuentas,
            'porCobrar' => $porCobrar,
            'cajaChica' => $cajaChica,
            'diferencia' => round($cajaChica - $balance['totales']['total'], 2),
            'puedeEditar' => (bool) auth()->user()?->can('legal.apertura'),
        ]);
    }

    private function anio(): int
    {
        $anio = (int) $this->anio;

        return $anio >= 2000 && $anio <= 2100 ? $anio : (int) now()->year;
    }

    private function cargarArqueo(): void
    {
        $arqueo = AreaLegalArqueo::where('anio', $this->anio())->first();
        $monto = fn (mixed $valor): string => (float) $valor > 0 ? number_format((float) $valor, 2, '.', '') : '';

        $this->arqueoFecha = $arqueo?->fecha?->toDateString() ?? now()->toDateString();
        $this->efectivo = $monto($arqueo?->efectivo);
        $this->yape = $monto($arqueo?->yape);
        $this->pendienteEntregar = $monto($arqueo?->pendiente_entregar);
    }

    private function autorizar(): void
    {
        abort_unless((bool) auth()->user()?->can('legal.apertura'), 403);
    }
}
