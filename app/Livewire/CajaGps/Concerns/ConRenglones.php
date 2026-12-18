<?php

namespace App\Livewire\CajaGps\Concerns;

use App\Models\CajaGpsMovimiento;
use App\Models\Client;
use App\Models\Credit;
use App\Support\AreaLegal\DatosDeClientes;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

/**
 * Lo común de Ingreso y Egreso de la caja del GPS: el mes que se mira, la búsqueda y el formulario de
 * un renglón (el mismo en las dos pantallas, porque un renglón puede traer ingreso y egresos a la
 * vez). La pantalla que lo usa dice cuál es su permiso con permiso(). Los datos del cliente se jalan
 * con el mismo buscador de solo lectura de la caja del Área Legal (DatosDeClientes).
 */
trait ConRenglones
{
    /** Año y mes que se miran. Van como texto porque llegan de la dirección; se leen con periodo(). */
    #[Url(as: 'anio')]
    public string $anio = '';

    #[Url(as: 'mes')]
    public string $mes = '';

    #[Url(as: 'buscar', except: '')]
    public string $buscar = '';

    public bool $formularioAbierto = false;

    public ?int $editando = null;

    public string $fecha = '';

    public string $descripcion = '';

    public string $placa = '';

    public ?int $clienteId = null;

    public ?int $creditoId = null;

    public string $expediente = '';

    public string $codigo = '';

    public string $clienteNombre = '';

    public string $montoPrestamo = '';

    public string $ingreso = '';

    public string $formaPago = '';

    public string $egresoRuhavik = '';

    public string $egresoPenalidad = '';

    public string $textoCliente = '';

    /** @var list<array{credito: ?int, cliente: int, titulo: string, detalle: string}> */
    public array $opcionesCliente = [];

    public bool $sinCoincidencias = false;

    /** Permiso de la pantalla: gps.ingresos o gps.egresos. */
    abstract protected function permiso(): string;

    public function mountConRenglones(): void
    {
        [$anio, $mes] = $this->periodo();
        $this->anio = (string) $anio;
        $this->mes = (string) $mes;
    }

    /**
     * El año y el mes que se miran; lo que no sea un mes válido cae en el mes de hoy.
     *
     * @return array{0: int, 1: int}
     */
    protected function periodo(): array
    {
        $anio = (int) $this->anio;
        $mes = (int) $this->mes;

        return [
            $anio >= 2000 && $anio <= 2100 ? $anio : (int) now()->year,
            $mes >= 1 && $mes <= 12 ? $mes : (int) now()->month,
        ];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'descripcion' => ['required', 'string', 'max:255'],
            'placa' => ['nullable', 'string', 'max:40'],
            'expediente' => ['nullable', 'string', 'max:20'],
            'codigo' => ['nullable', 'string', 'max:20'],
            'clienteNombre' => ['nullable', 'string', 'max:160'],
            'montoPrestamo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'ingreso' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'formaPago' => [Rule::requiredIf(fn (): bool => (float) $this->ingreso > 0), 'nullable', Rule::in(CajaGpsMovimiento::FORMAS_PAGO)],
            'egresoRuhavik' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'egresoPenalidad' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        return [
            'fecha' => 'fecha', 'descripcion' => 'descripción', 'placa' => 'placa', 'clienteNombre' => 'nombre',
            'montoPrestamo' => 'monto del préstamo', 'ingreso' => 'ingreso', 'formaPago' => 'forma de pago',
            'egresoRuhavik' => 'egreso Ruhavik', 'egresoPenalidad' => 'penalidad',
        ];
    }

    /** Abre el formulario en blanco, con la fecha de hoy. */
    public function nuevo(): void
    {
        $this->autorizar();
        $this->limpiarFormulario();
        $this->fecha = now()->toDateString();
        $this->abrirFormulario();
    }

    public function editar(int $id): void
    {
        $this->autorizar();
        $movimiento = CajaGpsMovimiento::findOrFail($id);
        $this->limpiarFormulario();

        $this->editando = $movimiento->id;
        $this->fecha = $movimiento->fecha->toDateString();
        $this->descripcion = $movimiento->descripcion;
        $this->placa = (string) $movimiento->placa;
        $this->clienteId = $movimiento->client_id;
        $this->creditoId = $movimiento->credit_id;
        $this->expediente = (string) $movimiento->expediente;
        $this->codigo = (string) $movimiento->codigo;
        $this->clienteNombre = (string) $movimiento->cliente_nombre;
        $this->montoPrestamo = $movimiento->monto_prestamo !== null ? (string) $movimiento->monto_prestamo : '';
        $this->ingreso = self::montoDelFormulario($movimiento->ingreso);
        $this->formaPago = (string) $movimiento->forma_pago;
        $this->egresoRuhavik = self::montoDelFormulario($movimiento->egreso_ruhavik);
        $this->egresoPenalidad = self::montoDelFormulario($movimiento->egreso_penalidad);
        $this->abrirFormulario();
    }

    public function cerrarFormulario(): void
    {
        $this->limpiarFormulario();
    }

    public function buscarClientes(): void
    {
        $this->opcionesCliente = DatosDeClientes::buscar($this->textoCliente);
        $this->sinCoincidencias = $this->opcionesCliente === [] && mb_strlen(trim($this->textoCliente)) >= 2;
    }

    public function elegirPrestamo(int $creditoId): void
    {
        $credito = Credit::with('client')->find($creditoId);
        if ($credito !== null) {
            $this->llenarCliente(DatosDeClientes::delPrestamo($credito));
        }
    }

    public function elegirCliente(int $clienteId): void
    {
        $cliente = Client::find($clienteId);
        if ($cliente !== null) {
            $this->llenarCliente(DatosDeClientes::delCliente($cliente));
        }
    }

    /** Suelta el enlace con el cliente del sistema; lo escrito en el renglón se queda. */
    public function soltarCliente(): void
    {
        $this->clienteId = null;
        $this->creditoId = null;
    }

    public function guardar(): void
    {
        $this->autorizar();
        $this->validate();

        $montos = [
            'ingreso' => round((float) $this->ingreso, 2),
            'egreso_ruhavik' => round((float) $this->egresoRuhavik, 2),
            'egreso_penalidad' => round((float) $this->egresoPenalidad, 2),
        ];
        if (array_sum($montos) <= 0) {
            $this->addError('ingreso', 'Escribe al menos un monto: el ingreso o algún egreso.');

            return;
        }

        $usuario = auth()->user();
        $movimiento = $this->editando !== null ? CajaGpsMovimiento::findOrFail($this->editando) : new CajaGpsMovimiento([
            'origen' => 'manual',
            'usuario' => $usuario->username ?: $usuario->name,
            'registrado_por' => $usuario->id,
        ]);

        $movimiento->fill([
            'fecha' => $this->fecha,
            'descripcion' => trim($this->descripcion),
            'placa' => self::textoONada(mb_strtoupper($this->placa)),
            'client_id' => $this->clienteId,
            'credit_id' => $this->creditoId,
            'expediente' => self::textoONada($this->expediente),
            'codigo' => self::textoONada($this->codigo),
            'cliente_nombre' => self::textoONada($this->clienteNombre),
            'monto_prestamo' => $this->montoPrestamo === '' ? null : round((float) $this->montoPrestamo, 2),
            'forma_pago' => $montos['ingreso'] > 0 ? $this->formaPago : null,
        ] + $montos);
        $movimiento->save();

        // El renglón se queda a la vista: si es de otro mes, la pantalla pasa a ese mes.
        $this->anio = (string) $movimiento->periodo->year;
        $this->mes = (string) $movimiento->periodo->month;

        $this->dispatch('successAlert', ['message' => $this->editando !== null ? 'Renglón actualizado.' : 'Renglón registrado.']);
        $this->limpiarFormulario();
    }

    public function eliminar(int $id): void
    {
        $this->autorizar();
        CajaGpsMovimiento::findOrFail($id)->delete();
        if ($this->editando === $id) {
            $this->limpiarFormulario();
        }
        $this->dispatch('successAlert', ['message' => 'Renglón eliminado.']);
    }

    /** @return list<int> */
    protected function aniosDisponibles(): array
    {
        $conDatos = CajaGpsMovimiento::query()->selectRaw('DISTINCT YEAR(periodo) AS anio')->pluck('anio')->map(fn ($anio): int => (int) $anio)->all();
        $anios = array_unique([...$conDatos, (int) now()->year, $this->periodo()[0]]);
        rsort($anios);

        return array_values($anios);
    }

    /** @return array<int, string> */
    protected function meses(): array
    {
        $meses = [];
        for ($mes = 1; $mes <= 12; $mes++) {
            $meses[$mes] = ucfirst(Carbon::create(2000, $mes, 1)->locale('es')->translatedFormat('F'));
        }

        return $meses;
    }

    /**
     * Descripciones ya usadas, las más frecuentes primero, para no escribirlas distinto cada vez.
     *
     * @return list<string>
     */
    protected function descripcionesUsadas(): array
    {
        return CajaGpsMovimiento::query()->selectRaw('descripcion, COUNT(*) AS veces')
            ->groupBy('descripcion')->orderByDesc('veces')->limit(40)->pluck('descripcion')->all();
    }

    protected function autorizar(): void
    {
        abort_unless((bool) auth()->user()?->can($this->permiso()), 403);
    }

    /**
     * @param  array{client_id: ?int, credit_id: ?int, expediente: string, codigo: string, cliente_nombre: string, placa: string, monto_prestamo: string}  $datos
     */
    private function llenarCliente(array $datos): void
    {
        $this->clienteId = $datos['client_id'];
        $this->creditoId = $datos['credit_id'];
        $this->expediente = $datos['expediente'];
        $this->codigo = $datos['codigo'];
        $this->clienteNombre = $datos['cliente_nombre'];
        $this->placa = $datos['placa'];
        $this->montoPrestamo = $datos['monto_prestamo'];
        $this->textoCliente = '';
        $this->opcionesCliente = [];
        $this->sinCoincidencias = false;
    }

    /** Abre el formulario y lo trae a la vista (al editar un renglón de abajo queda lejos). */
    private function abrirFormulario(): void
    {
        $this->formularioAbierto = true;
        $this->dispatch('gps-formulario');
    }

    private function limpiarFormulario(): void
    {
        $this->reset([
            'formularioAbierto', 'editando', 'fecha', 'descripcion', 'placa',
            'clienteId', 'creditoId', 'expediente', 'codigo', 'clienteNombre', 'montoPrestamo', 'ingreso', 'formaPago',
            'egresoRuhavik', 'egresoPenalidad', 'textoCliente', 'opcionesCliente', 'sinCoincidencias',
        ]);
        $this->resetErrorBag();
    }

    private static function textoONada(string $texto): ?string
    {
        $texto = trim($texto);

        return $texto === '' ? null : $texto;
    }

    /** Un monto en cero va como casilla vacía. */
    private static function montoDelFormulario(mixed $monto): string
    {
        return (float) $monto > 0 ? number_format((float) $monto, 2, '.', '') : '';
    }
}
