<?php

namespace App\Livewire\AreaLegal\Concerns;

use App\Models\AreaLegalMovimiento;
use App\Models\Client;
use App\Models\Credit;
use App\Models\SigmAviso;
use App\Support\AreaLegal\DatosDeClientes;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

/**
 * Lo común de Ingreso y Egreso del Área Legal: el mes que se mira, la búsqueda y el formulario de un
 * renglón (el mismo en las dos pantallas, porque un renglón puede traer ingreso y egresos a la vez).
 * La pantalla que lo usa dice cuál es su permiso con permiso().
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

    public string $tipo = 'varios';

    public string $descripcion = '';

    public string $placa = '';

    public string $sigmConstitucion = '';

    public string $sigmCancelacion = '';

    public ?int $clienteId = null;

    public ?int $creditoId = null;

    public string $expediente = '';

    public string $codigo = '';

    public string $clienteNombre = '';

    public string $montoPrestamo = '';

    public string $ingreso = '';

    public string $formaPago = '';

    public string $egresoSigm = '';

    public string $egresoNotaria = '';

    public string $egresoOtros = '';

    public string $textoCliente = '';

    /** @var list<array{credito: ?int, cliente: int, titulo: string, detalle: string}> */
    public array $opcionesCliente = [];

    public bool $sinCoincidencias = false;

    /** Permiso de la pantalla: legal.ingresos o legal.egresos. */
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
            'tipo' => ['required', Rule::in(array_keys(AreaLegalMovimiento::TIPOS))],
            'descripcion' => ['required', 'string', 'max:255'],
            'placa' => ['nullable', 'string', 'max:40'],
            'sigmConstitucion' => ['nullable', 'string', 'max:40'],
            'sigmCancelacion' => ['nullable', 'string', 'max:40'],
            'expediente' => ['nullable', 'string', 'max:20'],
            'codigo' => ['nullable', 'string', 'max:20'],
            'clienteNombre' => ['nullable', 'string', 'max:160'],
            'montoPrestamo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'ingreso' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'formaPago' => [Rule::requiredIf(fn (): bool => (float) $this->ingreso > 0), 'nullable', Rule::in(AreaLegalMovimiento::FORMAS_PAGO)],
            'egresoSigm' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'egresoNotaria' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'egresoOtros' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ];
    }

    /** @return array<string, string> */
    public function validationAttributes(): array
    {
        return [
            'fecha' => 'fecha', 'descripcion' => 'descripción', 'placa' => 'placa', 'clienteNombre' => 'nombre',
            'montoPrestamo' => 'monto del préstamo', 'ingreso' => 'ingreso', 'formaPago' => 'forma de pago',
            'egresoSigm' => 'egreso SIGM', 'egresoNotaria' => 'egreso de notaría', 'egresoOtros' => 'otros egresos',
            'sigmConstitucion' => 'formulario de constitución', 'sigmCancelacion' => 'formulario de cancelación',
        ];
    }

    /** Abre el formulario en blanco, con lo que el área anota siempre en cada tipo de trámite. */
    public function nuevo(string $tipo = 'varios'): void
    {
        $this->autorizar();
        $this->limpiarFormulario();
        $this->tipo = array_key_exists($tipo, AreaLegalMovimiento::TIPOS) ? $tipo : 'varios';
        $this->fecha = now()->toDateString();
        $this->porDefectoDelTipo();
        $this->abrirFormulario();
    }

    public function updatedTipo(): void
    {
        if ($this->editando === null) {
            $this->porDefectoDelTipo();
        }
    }

    public function editar(int $id): void
    {
        $this->autorizar();
        $movimiento = AreaLegalMovimiento::findOrFail($id);
        $this->limpiarFormulario();

        $this->editando = $movimiento->id;
        $this->fecha = $movimiento->fecha->toDateString();
        $this->tipo = $movimiento->tipo;
        $this->descripcion = $movimiento->descripcion;
        $this->placa = (string) $movimiento->placa;
        $this->sigmConstitucion = (string) $movimiento->sigm_constitucion;
        $this->sigmCancelacion = (string) $movimiento->sigm_cancelacion;
        $this->clienteId = $movimiento->client_id;
        $this->creditoId = $movimiento->credit_id;
        $this->expediente = (string) $movimiento->expediente;
        $this->codigo = (string) $movimiento->codigo;
        $this->clienteNombre = (string) $movimiento->cliente_nombre;
        $this->montoPrestamo = $movimiento->monto_prestamo !== null ? (string) $movimiento->monto_prestamo : '';
        $this->ingreso = self::montoDelFormulario($movimiento->ingreso);
        $this->formaPago = (string) $movimiento->forma_pago;
        $this->egresoSigm = self::montoDelFormulario($movimiento->egreso_sigm);
        $this->egresoNotaria = self::montoDelFormulario($movimiento->egreso_notaria);
        $this->egresoOtros = self::montoDelFormulario($movimiento->egreso_otros);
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
            'egreso_sigm' => round((float) $this->egresoSigm, 2),
            'egreso_notaria' => round((float) $this->egresoNotaria, 2),
            'egreso_otros' => round((float) $this->egresoOtros, 2),
        ];
        if (array_sum($montos) <= 0) {
            $this->addError('ingreso', 'Escribe al menos un monto: el ingreso o algún egreso.');

            return;
        }

        $usuario = auth()->user();
        $movimiento = $this->editando !== null ? AreaLegalMovimiento::findOrFail($this->editando) : new AreaLegalMovimiento([
            'origen' => 'manual',
            'usuario' => $usuario->username ?: $usuario->name,
            'registrado_por' => $usuario->id,
        ]);

        $movimiento->fill([
            'fecha' => $this->fecha,
            'tipo' => $this->tipo,
            'descripcion' => trim($this->descripcion),
            'placa' => self::textoONada(mb_strtoupper($this->placa)),
            'sigm_constitucion' => self::textoONada($this->sigmConstitucion),
            'sigm_cancelacion' => self::textoONada($this->sigmCancelacion),
            'client_id' => $this->clienteId,
            'credit_id' => $this->creditoId,
            'expediente' => self::textoONada($this->expediente),
            'codigo' => self::textoONada($this->codigo),
            'cliente_nombre' => self::textoONada($this->clienteNombre),
            'monto_prestamo' => $this->montoPrestamo === '' ? null : round((float) $this->montoPrestamo, 2),
            'forma_pago' => $montos['ingreso'] > 0 ? $this->formaPago : null,
        ] + $montos);

        if ($movimiento->sigm_aviso_id === null) {
            $movimiento->sigm_aviso_id = $this->registroSigmLibre($movimiento);
        }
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
        AreaLegalMovimiento::findOrFail($id)->delete();
        if ($this->editando === $id) {
            $this->limpiarFormulario();
        }
        $this->dispatch('successAlert', ['message' => 'Renglón eliminado.']);
    }

    /** @return list<int> */
    protected function aniosDisponibles(): array
    {
        $conDatos = AreaLegalMovimiento::query()->selectRaw('DISTINCT YEAR(periodo) AS anio')->pluck('anio')->map(fn ($anio): int => (int) $anio)->all();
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

    /** Descripciones ya usadas, las más frecuentes primero, para no escribirlas distinto cada vez. */
    protected function descripcionesUsadas(): array
    {
        return AreaLegalMovimiento::query()->selectRaw('descripcion, COUNT(*) AS veces')
            ->groupBy('descripcion')->orderByDesc('veces')->limit(40)->pluck('descripcion')->all();
    }

    protected function autorizar(): void
    {
        abort_unless((bool) auth()->user()?->can($this->permiso()), 403);
    }

    /**
     * @param  array{client_id: ?int, credit_id: ?int, expediente: string, codigo: string, cliente_nombre: string, placa: string, monto_prestamo: string, sigm_constitucion: string}  $datos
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
        if ($datos['sigm_constitucion'] !== '') {
            $this->sigmConstitucion = $datos['sigm_constitucion'];
        }
        $this->textoCliente = '';
        $this->opcionesCliente = [];
        $this->sinCoincidencias = false;
    }

    /** En una constitución o cancelación, la descripción y la tasa SIGM que el área anota siempre. */
    private function porDefectoDelTipo(): void
    {
        $deOtroTipo = [AreaLegalMovimiento::DESCRIPCION_CONSTITUCION, AreaLegalMovimiento::DESCRIPCION_CANCELACION];
        $propia = match ($this->tipo) {
            'constitucion' => AreaLegalMovimiento::DESCRIPCION_CONSTITUCION,
            'cancelacion' => AreaLegalMovimiento::DESCRIPCION_CANCELACION,
            default => null,
        };

        if ($propia !== null) {
            if ($this->descripcion === '' || in_array($this->descripcion, $deOtroTipo, true)) {
                $this->descripcion = $propia;
            }
            if ($this->egresoSigm === '') {
                $this->egresoSigm = number_format(SigmAviso::TASA_SIGM, 2, '.', '');
            }
        } elseif (in_array($this->descripcion, $deOtroTipo, true)) {
            $this->descripcion = '';
        }
    }

    /**
     * El registro SIGM del sistema con el N° de formulario de una constitución escrita a mano, si
     * todavía no tiene renglón: así deja de salir como pendiente de cobrar.
     */
    private function registroSigmLibre(AreaLegalMovimiento $movimiento): ?int
    {
        if ($movimiento->tipo !== 'constitucion' || $movimiento->sigm_constitucion === null) {
            return null;
        }

        return SigmAviso::query()
            ->where('tipo', 'constitucion')->where('estado', '!=', 'anulado')
            ->where('nro_formulario', $movimiento->sigm_constitucion)
            ->whereNotIn('id', AreaLegalMovimiento::query()->whereNotNull('sigm_aviso_id')->select('sigm_aviso_id'))
            ->value('id');
    }

    /** Abre el formulario y lo trae a la vista (al editar un renglón de abajo queda lejos). */
    private function abrirFormulario(): void
    {
        $this->formularioAbierto = true;
        $this->dispatch('legal-formulario');
    }

    private function limpiarFormulario(): void
    {
        $this->reset([
            'formularioAbierto', 'editando', 'fecha', 'tipo', 'descripcion', 'placa', 'sigmConstitucion', 'sigmCancelacion',
            'clienteId', 'creditoId', 'expediente', 'codigo', 'clienteNombre', 'montoPrestamo', 'ingreso', 'formaPago',
            'egresoSigm', 'egresoNotaria', 'egresoOtros', 'textoCliente', 'opcionesCliente', 'sinCoincidencias',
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
