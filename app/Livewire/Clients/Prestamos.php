<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Support\EdicionCredito;
use App\Support\MoraDeLosPrestamos;
use App\Support\RutaExpediente;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Pestaña "Préstamos" de /clients/{id}/edit (10/10/2026, Antony, ficha 27):
 * lista los créditos del cliente y el botón "Nuevo préstamo" muestra el mismo
 * formulario de /credits/create/{id} AQUÍ, dentro de la pestaña. El formulario
 * se monta oculto junto con la pestaña y se abre/cierra solo con Alpine (sin
 * viaje al servidor ni morph de la tabla: con 100+ créditos tardaba). Al
 * guardar, el alta avisa con el evento `prestamo-creado`, el formulario se
 * cierra y la tabla se vuelve a pintar con el crédito nuevo resaltado.
 */
class Prestamos extends Component
{
    public int $clientId;

    /** Crédito recién guardado desde esta pestaña: su fila sale resaltada. */
    public ?int $recienCreado = null;

    /** 20/11: préstamo cuyo paso a paso muestra la ruta de la ficha (null = el de la ruta). */
    #[Reactive]
    public ?int $prestamo = null;

    public bool $puedeVerCreditos = false;

    public bool $puedeCrear = false;

    /** 06/11: por qué no se le puede prestar (cliente cesado); null si se puede. */
    public ?string $bloqueoPrestamo = null;

    public function mount(int $id, ?int $prestamo = null): void
    {
        $client = Client::findOrFail($id);
        $this->clientId = $client->id;
        $this->prestamo = $prestamo;

        $user = auth()->user();
        $this->puedeVerCreditos = $user?->can('creditos') ?? false;
        // Misma regla que Credits\Create::mount: el analista (scope propio) ve, no crea.
        $this->puedeCrear = $this->puedeVerCreditos && ! ($user?->can('clientes.scope-propio') ?? false);
        // 06/11 (Antony, #29531): a un cliente cesado no se le presta hasta darlo de alta.
        $this->bloqueoPrestamo = $client->bloqueoParaPrestamos();
    }

    #[On('prestamo-creado')]
    public function alCrearPrestamo(int $id): void
    {
        $this->recienCreado = $id;
    }

    /**
     * Créditos del cliente (todos menos los eliminados), del más reciente al
     * más antiguo, con lo pagado y el saldo del cronograma en una sola consulta.
     *
     * @return array{credits: Collection<int, Credit>, resumen: array<int, array{pagado: float, saldo: float}>}
     */
    private function creditos(): array
    {
        $credits = Credit::query()
            ->where('client_id', $this->clientId)
            ->where('situacion', '<>', 'Eliminado')
            ->with('user:id,name,username')
            ->orderByDesc('fecha_prestamo')
            ->orderByDesc('id')
            ->get();

        $resumen = [];
        if ($credits->isNotEmpty()) {
            $filas = CreditInstallment::query()
                ->whereIn('credit_id', $credits->pluck('id'))
                // Alias distintos de las columnas: `pagado` existe en la tabla y el modelo lo castea a booleano.
                ->selectRaw('credit_id, COALESCE(SUM(importe_aplicado + interes_aplicado), 0) total_pagado, COALESCE(SUM(importe_cuota + importe_interes - importe_aplicado - interes_aplicado), 0) saldo_pendiente')
                ->groupBy('credit_id')
                ->get();
            foreach ($filas as $f) {
                $resumen[(int) $f->credit_id] = ['pagado' => (float) $f->total_pagado, 'saldo' => max(0.0, (float) $f->saldo_pendiente)];
            }
        }

        return ['credits' => $credits, 'resumen' => $resumen];
    }

    public function render()
    {
        $client = Client::findOrFail($this->clientId);
        ['credits' => $credits, 'resumen' => $resumen] = $this->creditos();
        $activos = $credits->where('situacion', 'Activo')->count();

        // 20/11: cuál es el préstamo del paso a paso y cuáles se pueden editar todavía (EdicionCredito: hoy,
        // o con permiso de histórico, y sin contrato emitido).
        $conContrato = EdicionCredito::conContrato($credits->where('situacion', 'Activo')->pluck('id'));
        $edicion = [];
        foreach ($credits->where('situacion', 'Activo') as $credit) {
            $tieneContrato = in_array((int) $credit->id, $conContrato, true);
            $edicion[$credit->id] = ['contrato' => $tieneContrato, 'editable' => EdicionCredito::motivoBloqueo(auth()->user(), $credit, $tieneContrato) === null];
        }

        return view('livewire.clients.prestamos', [
            'client' => $client,
            'credits' => $credits,
            'resumen' => $resumen,
            // 04/12 (Antony): mora, mora acumulada pagada, excedente y mora acumulada pendiente de cada préstamo,
            // las mismas columnas del historial de la ficha.
            'mora' => MoraDeLosPrestamos::porCredito($credits),
            'edicion' => $edicion,
            'prestamoDeLaRuta' => RutaExpediente::de($client, $this->prestamo)['credito'],
            'conteo' => $credits->count().($activos > 0 ? ' · '.$activos.($activos === 1 ? ' activo' : ' activos') : ''),
        ]);
    }
}
