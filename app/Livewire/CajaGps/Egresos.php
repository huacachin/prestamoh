<?php

namespace App\Livewire\CajaGps;

use App\Livewire\CajaGps\Concerns\ConRenglones;
use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use App\Models\Client;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * GPS · Egreso (18/12/2026): lo gastado en el mes por la caja propia del GPS, en los tres rubros del
 * Excel que se llevaba a mano. Dos van por renglón —Ruhavik (equipos, suscripciones, pasajes,
 * anuncios…) y Penalidad— y el tercero, la recarga de SIM, va por equipo: debajo de los renglones
 * sale la lista de equipos con lo recargado a cada uno en el mes, como la hoja «Recarga» del libro.
 */
class Egresos extends Component
{
    use ConRenglones;

    /** Muestra también los equipos dados de baja, para corregirlos o volver a activarlos. */
    public bool $verBajas = false;

    public bool $equipoAbierto = false;

    public ?int $equipoEditando = null;

    public string $equipoPlaca = '';

    public string $equipoExpediente = '';

    public string $equipoInstalacion = '';

    public string $equipoOperador = '';

    public string $equipoNumero = '';

    public string $equipoModalidad = 'quincenal';

    public bool $equipoActivo = true;

    public bool $equipoCuentaEnCaja = true;

    protected function permiso(): string
    {
        return 'gps.egresos';
    }

    /** Anota lo recargado a un equipo en el mes que se mira; en cero o vacío, quita la recarga. */
    public function anotarRecarga(int $equipoId, mixed $monto = null): void
    {
        $this->autorizar();
        $equipo = CajaGpsEquipo::findOrFail($equipoId);

        $monto = is_string($monto) ? str_replace(',', '', trim($monto)) : $monto;
        if ($monto !== null && $monto !== '' && (! is_numeric($monto) || (float) $monto < 0 || (float) $monto > 9999)) {
            $this->dispatch('errorAlert', ['message' => 'Escribe un monto válido para la recarga.']);

            return;
        }

        $recarga = $this->recargaDelMes($equipo);
        if (round((float) $monto, 2) <= 0) {
            $recarga?->delete();

            return;
        }

        $recarga ??= new CajaGpsRecarga(['equipo_id' => $equipo->id, 'periodo' => $this->primerDia()->toDateString(), 'registrado_por' => auth()->id()]);
        $recarga->monto = round((float) $monto, 2);
        $recarga->save();
    }

    /**
     * Anota la recarga usual a los equipos activos de una lista (quincenal o fin de mes) que todavía
     * no la tienen en el mes: lo que en el Excel era marcar un 5 en cada fila.
     */
    public function recargarLosQueFaltan(string $modalidad): void
    {
        $this->autorizar();
        if (! in_array($modalidad, ['quincenal', 'fin_de_mes'], true)) {
            return;
        }
        [$anio, $mes] = $this->periodo();
        $periodo = $this->primerDia()->toDateString();

        $faltan = CajaGpsEquipo::query()->delMes($anio, $mes)->where('activo', true)->where('modalidad', $modalidad)
            ->whereDoesntHave('recargas', fn (Builder $recarga) => $recarga->whereDate('periodo', $periodo))
            ->pluck('id');

        foreach ($faltan as $equipoId) {
            CajaGpsRecarga::create(['equipo_id' => $equipoId, 'periodo' => $periodo, 'monto' => CajaGpsRecarga::MONTO_USUAL, 'registrado_por' => auth()->id()]);
        }

        $this->dispatch('successAlert', ['message' => $faltan->isEmpty()
            ? 'Todos los equipos de esa lista ya tienen su recarga del mes.'
            : 'Se anotó la recarga de S/ '.number_format(CajaGpsRecarga::MONTO_USUAL, 2).' a '.$faltan->count().' equipo(s).']);
    }

    public function nuevoEquipo(): void
    {
        $this->autorizar();
        $this->limpiarEquipo();
        $this->equipoInstalacion = now()->toDateString();
        $this->equipoAbierto = true;
        $this->dispatch('gps-equipo');
    }

    public function editarEquipo(int $id): void
    {
        $this->autorizar();
        $equipo = CajaGpsEquipo::findOrFail($id);
        $this->limpiarEquipo();

        $this->equipoEditando = $equipo->id;
        $this->equipoPlaca = $equipo->placa;
        $this->equipoExpediente = (string) $equipo->expediente;
        $this->equipoInstalacion = (string) $equipo->fecha_instalacion?->toDateString();
        $this->equipoOperador = (string) $equipo->operador;
        $this->equipoNumero = (string) $equipo->numero;
        $this->equipoModalidad = $equipo->modalidad;
        $this->equipoActivo = $equipo->activo;
        $this->equipoCuentaEnCaja = $equipo->cuenta_en_caja;
        $this->equipoAbierto = true;
        $this->dispatch('gps-equipo');
    }

    public function cerrarEquipo(): void
    {
        $this->limpiarEquipo();
    }

    public function guardarEquipo(): void
    {
        $this->autorizar();
        $this->validate([
            'equipoPlaca' => ['required', 'string', 'max:40'],
            'equipoExpediente' => ['nullable', 'string', 'max:20'],
            'equipoInstalacion' => ['nullable', 'date_format:Y-m-d'],
            'equipoOperador' => ['nullable', 'string', 'max:30'],
            'equipoNumero' => ['nullable', 'string', 'max:30'],
            'equipoModalidad' => ['required', Rule::in(array_keys(CajaGpsEquipo::MODALIDADES))],
        ], [], [
            'equipoPlaca' => 'placa', 'equipoExpediente' => 'expediente', 'equipoInstalacion' => 'fecha de instalación',
            'equipoOperador' => 'operador de la SIM', 'equipoNumero' => 'número de la SIM', 'equipoModalidad' => 'lista de recarga',
        ]);

        $expediente = trim($this->equipoExpediente);
        $equipo = $this->equipoEditando !== null ? CajaGpsEquipo::findOrFail($this->equipoEditando) : new CajaGpsEquipo(['registrado_por' => auth()->id()]);
        $equipo->fill([
            'placa' => mb_strtoupper(trim($this->equipoPlaca)),
            'expediente' => $expediente === '' ? null : $expediente,
            'client_id' => $this->clienteDelExpediente($expediente),
            'fecha_instalacion' => $this->equipoInstalacion ?: null,
            'operador' => trim($this->equipoOperador) === '' ? null : mb_strtoupper(trim($this->equipoOperador)),
            'numero' => trim($this->equipoNumero) === '' ? null : trim($this->equipoNumero),
            'modalidad' => $this->equipoModalidad,
            'activo' => $this->equipoActivo,
            'cuenta_en_caja' => $this->equipoCuentaEnCaja,
        ]);
        $equipo->save();

        $this->dispatch('successAlert', ['message' => $this->equipoEditando !== null ? 'Equipo actualizado.' : 'Equipo registrado.']);
        $this->limpiarEquipo();
    }

    /** Solo se elimina un equipo sin recargas anotadas; el que ya tiene se da de baja. */
    public function eliminarEquipo(int $id): void
    {
        $this->autorizar();
        $equipo = CajaGpsEquipo::findOrFail($id);
        if ($equipo->recargas()->exists()) {
            $this->dispatch('errorAlert', ['message' => 'Ese equipo ya tiene recargas anotadas: márcalo como dado de baja en vez de eliminarlo.']);

            return;
        }

        $equipo->delete();
        $this->limpiarEquipo();
        $this->dispatch('successAlert', ['message' => 'Equipo eliminado.']);
    }

    public function render(): View
    {
        [$anio, $mes] = $this->periodo();

        $renglones = CajaGpsMovimiento::query()->delMes($anio, $mes)->conEgreso()
            ->buscar($this->buscar)->enOrden()->get();

        $equipos = $this->equiposDelMes($anio, $mes);
        $totales = [
            'ruhavik' => (float) $renglones->sum('egreso_ruhavik'),
            'penalidad' => (float) $renglones->sum('egreso_penalidad'),
            'recarga' => (float) $equipos->where('cuenta_en_caja', true)->sum('recargado'),
        ];

        return view('livewire.caja-gps.egresos', [
            'renglones' => $renglones,
            'equipos' => $equipos->groupBy('modalidad'),
            'hayEquipos' => $equipos->isNotEmpty(),
            'deBaja' => CajaGpsEquipo::where('activo', false)->count(),
            'totales' => $totales,
            'total' => round(array_sum($totales), 2),
            'anios' => $this->aniosDisponibles(),
            'meses' => $this->meses(),
            'descripciones' => $this->formularioAbierto ? $this->descripcionesUsadas() : [],
            'formasDePago' => CajaGpsMovimiento::FORMAS_PAGO,
            'modalidades' => CajaGpsEquipo::MODALIDADES,
            'operadores' => $this->equipoAbierto ? CajaGpsEquipo::query()->whereNotNull('operador')->distinct()->orderBy('operador')->pluck('operador')->all() : [],
            'nombreDelMes' => $this->meses()[$mes].' '.$anio,
            'montoUsual' => CajaGpsRecarga::MONTO_USUAL,
        ]);
    }

    /**
     * Los equipos que tocan en el mes, cada uno con lo recargado en él (`recargado`).
     *
     * @return Collection<int, CajaGpsEquipo>
     */
    private function equiposDelMes(int $anio, int $mes): Collection
    {
        $periodo = $this->primerDia()->toDateString();
        $texto = trim($this->buscar);

        return CajaGpsEquipo::query()
            ->where(function (Builder $q) use ($anio, $mes): void {
                $q->where(fn (Builder $delMes) => $delMes->delMes($anio, $mes));
                if ($this->verBajas) {
                    $q->orWhere('activo', false);
                }
            })
            ->when($texto !== '', function (Builder $q) use ($texto): void {
                $como = '%'.addcslashes($texto, '%_\\').'%';
                $q->where(fn (Builder $campos) => $campos->where('placa', 'like', $como)->orWhere('expediente', 'like', $como)->orWhere('numero', 'like', $como));
            })
            ->withSum(['recargas as recargado' => fn (Builder $recarga) => $recarga->whereDate('periodo', $periodo)], 'monto')
            ->enOrden()->get();
    }

    private function recargaDelMes(CajaGpsEquipo $equipo): ?CajaGpsRecarga
    {
        return $equipo->recargas()->whereDate('periodo', $this->primerDia()->toDateString())->first();
    }

    private function primerDia(): Carbon
    {
        [$anio, $mes] = $this->periodo();

        return Carbon::create($anio, $mes, 1);
    }

    /** El cliente titular con ese expediente, si hay uno solo: el enlace es de lectura. */
    private function clienteDelExpediente(string $expediente): ?int
    {
        if ($expediente === '' || ! ctype_digit($expediente)) {
            return null;
        }
        $clientes = Client::query()->titulares()->where('expediente', (int) $expediente)->limit(2)->pluck('id');

        return $clientes->count() === 1 ? (int) $clientes->first() : null;
    }

    private function limpiarEquipo(): void
    {
        $this->reset([
            'equipoAbierto', 'equipoEditando', 'equipoPlaca', 'equipoExpediente', 'equipoInstalacion', 'equipoOperador',
            'equipoNumero', 'equipoModalidad', 'equipoActivo', 'equipoCuentaEnCaja',
        ]);
        $this->resetErrorBag();
    }
}
