<?php

namespace App\Livewire\AreaLegal;

use App\Livewire\AreaLegal\Concerns\ConRenglones;
use App\Models\AreaLegalMovimiento;
use App\Models\SigmAviso;
use App\Support\AreaLegal\DatosDeClientes;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Área Legal · Ingreso (18/12/2026): lo cobrado en el mes por la caja propia del área —
 * constituciones SIGM, asesoría, trámites—, con su forma de pago. Arriba salen las constituciones
 * que ya se registraron en la pestaña Documentos → SIGM y todavía no se cobran aquí: el renglón se
 * arma solo con los datos del cliente y el egreso SIGM, y la persona solo pone lo cobrado (el monto
 * lo decide ella en cada caso) y la forma de pago.
 */
class Ingresos extends Component
{
    use ConRenglones;

    protected function permiso(): string
    {
        return 'legal.ingresos';
    }

    /** Cobra una constitución registrada en el SIGM: crea su renglón con lo cobrado y la tasa SIGM. */
    public function cobrarConstitucion(int $avisoId, mixed $monto = null, string $formaPago = ''): void
    {
        $this->autorizar();

        $monto = is_string($monto) ? str_replace(',', '', trim($monto)) : $monto;
        if ($monto === null || $monto === '' || ! is_numeric($monto) || (float) $monto < 0) {
            $this->dispatch('errorAlert', ['message' => 'Escribe el monto cobrado.']);

            return;
        }
        if ((float) $monto > 0 && ! in_array($formaPago, AreaLegalMovimiento::FORMAS_PAGO, true)) {
            $this->dispatch('errorAlert', ['message' => 'Elige la forma de pago.']);

            return;
        }

        $aviso = SigmAviso::with('garantia.credit.client')
            ->where('tipo', 'constitucion')->where('estado', '!=', 'anulado')->find($avisoId);
        if ($aviso === null || AreaLegalMovimiento::where('sigm_aviso_id', $avisoId)->exists()) {
            $this->dispatch('errorAlert', ['message' => 'Esa constitución ya tiene su renglón en la caja.']);

            return;
        }

        $credito = $aviso->garantia?->credit;
        $datos = $credito !== null ? DatosDeClientes::delPrestamo($credito) : [];
        $usuario = auth()->user();

        AreaLegalMovimiento::create([
            'fecha' => ($aviso->fecha_presentacion ?? $aviso->created_at)->toDateString(),
            'tipo' => 'constitucion',
            'descripcion' => AreaLegalMovimiento::DESCRIPCION_CONSTITUCION,
            'placa' => ($datos['placa'] ?? '') !== '' ? $datos['placa'] : null,
            'sigm_constitucion' => $aviso->nro_formulario,
            'client_id' => $datos['client_id'] ?? null,
            'credit_id' => $datos['credit_id'] ?? null,
            'expediente' => ($datos['expediente'] ?? '') !== '' ? $datos['expediente'] : null,
            'codigo' => ($datos['codigo'] ?? '') !== '' ? $datos['codigo'] : null,
            'cliente_nombre' => ($datos['cliente_nombre'] ?? '') !== '' ? $datos['cliente_nombre'] : null,
            'monto_prestamo' => ($datos['monto_prestamo'] ?? '') !== '' ? $datos['monto_prestamo'] : null,
            'ingreso' => round((float) $monto, 2),
            'forma_pago' => (float) $monto > 0 ? $formaPago : null,
            'egreso_sigm' => (float) ($aviso->tasa ?? SigmAviso::TASA_SIGM),
            'sigm_aviso_id' => $aviso->id,
            'usuario' => $usuario->username ?: $usuario->name,
            'registrado_por' => $usuario->id,
            'origen' => 'sigm',
        ]);

        $this->dispatch('successAlert', ['message' => 'Constitución registrada en la caja.']);
    }

    public function render(): View
    {
        [$anio, $mes] = $this->periodo();

        $renglones = AreaLegalMovimiento::query()->delMes($anio, $mes)->conIngreso()
            ->buscar($this->buscar)->enOrden()->get();

        return view('livewire.area-legal.ingresos', [
            'renglones' => $renglones,
            'total' => (float) $renglones->sum('ingreso'),
            'porFormaDePago' => $renglones->groupBy(fn (AreaLegalMovimiento $renglon): string => $renglon->forma_pago ?: 'Sin indicar')
                ->map(fn ($grupo): float => (float) $grupo->sum('ingreso'))->sortKeys()->all(),
            'pendientes' => DatosDeClientes::constitucionesPendientes($anio, $mes),
            'anios' => $this->aniosDisponibles(),
            'meses' => $this->meses(),
            'descripciones' => $this->formularioAbierto ? $this->descripcionesUsadas() : [],
            'formasDePago' => AreaLegalMovimiento::FORMAS_PAGO,
            'tipos' => AreaLegalMovimiento::TIPOS,
            'nombreDelMes' => $this->meses()[$mes].' '.$anio,
        ]);
    }
}
