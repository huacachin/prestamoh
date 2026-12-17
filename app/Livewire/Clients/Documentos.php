<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Models\ClientEmpresa;
use App\Models\Credit;
use App\Models\DocumentoCliente;
use App\Models\Vehiculo;
use App\Services\Documentos\GeneradorAnexo1;
use App\Services\Documentos\GeneradorAnexo2;
use App\Services\Documentos\GeneradorContrato;
use App\Services\Documentos\GeneradorDeclaracion;
use App\Services\Documentos\GeneradorSigm;
use App\Services\Documentos\Ocr\FormularioSigmIlegible;
use App\Services\Documentos\Ocr\LectorDeFormularioSigm;
use App\Services\Documentos\Ocr\LectorDeVoucher;
use App\Services\Documentos\Ocr\VoucherIlegible;
use App\Services\Factiliza;
use App\Support\Audit;
use App\Support\Auditoria\ConCapturaDeAuditoria;
use App\Support\ConReglasDeEliminacion;
use App\Support\ConSubidaDeArchivos;
use App\Support\Documentos\BancosVoucher;
use App\Support\Documentos\DomicilioLegal;
use App\Support\Documentos\ModelosContrato;
use App\Support\Documentos\Nacionalidades;
use App\Support\Documentos\Notarios;
use App\Support\HorarioEliminacion;
use App\Support\RutaExpediente;
use App\Support\Ubigeo;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Apartado "Documentos" del cliente: historial de documentos emitidos
 * (Anexo 1, Contrato, Anexo 2) con descargas en PDF y Word, y los modales de
 * generación del Anexo 1 (cronograma), del Contrato de garantía mobiliaria
 * (wizard con los 48 modelos del área — FASE 2) y del Anexo 2 (constancia de
 * entrega del monto: transcripción del voucher bancario + foto — FASE 3).
 *
 * Todo documento se emite congelando un snapshot: la lista solo lee de
 * documentos_cliente; la generación vive en GeneradorAnexo1/GeneradorContrato/
 * GeneradorAnexo2.
 * Validación SUAVE en el contrato: solo se bloquea lo imposible (deudor sin
 * nombre/DNI, sin vehículo, sin cronograma); el resto son campos editables
 * con defaults del sistema que van al snapshot tal como el usuario los deje.
 */
class Documentos extends Component
{
    use ConCapturaDeAuditoria;
    use ConReglasDeEliminacion;
    use ConSubidaDeArchivos;

    public int $clientId;

    // ── Estado del modal "Generar Anexo 1" ──
    public ?int $creditoId = null;

    /** Anexo 1: varios vehículos (28/08). @var array<int, int> */
    public array $anexoVehiculos = [];

    /** Valor tipeado por vehículo: [id => '12345.00']. @var array<int, string> */
    public array $anexoValores = [];

    public ?int $vehiculoId = null;   // contrato (selección por slot), no tocar

    /** Valor del vehículo (S/) editable; se guarda en la ficha del vehículo. */
    public string $valorVehiculo = '';

    /** Fecha del documento (Y-m-d del input date; el snapshot la lleva d/m/Y). */
    public string $fechaDoc = '';

    /** HTML de la vista previa (render 'previa' del snapshot) para el iframe. */
    public string $htmlPreview = '';

    // ── Estado del modal "Generar Contrato" (garantía mobiliaria — FASE 2) ──

    /** Correo hardcodeado del legacy: jamás se precarga como correo real. */
    private const CORREO_LEGACY = 'g@huacachin.com';

    /**
     * Opciones de estado civil del wizard (valor => etiqueta). Catálogo
     * CERRADO de 4, igual que la ficha del cliente: la Guía simple del área
     * lo fija así ("soltero, casado, divorciado, o viudo") — CONVIVIENTE no
     * existe en las maestras y la ficha nunca pudo guardarlo.
     */
    public const ESTADOS_CIVILES = [
        'SOLTERO' => 'Soltero(a)',
        'CASADO' => 'Casado(a)',
        'DIVORCIADO' => 'Divorciado(a)',
        'VIUDO' => 'Viudo(a)',
    ];

    /**
     * DECISIONES del contrato (la Guía simple §5): el asesor no elige entre
     * los 48 nombres — responde garantía, n° de vehículos, presente/futuro
     * por vehículo y destino del depósito, y el modelo se RESUELVE solo
     * (ModelosContrato::resolver). El sexo sale de la ficha y las personas
     * del codeudor/empresa.
     *
     * Garantía y destino nacen EN BLANCO (Trello #146, Área Legal, 16/12/2026:
     * «que no se rellene automático»): antes abrían en «Con GPS» y «Cuenta
     * del deudor» y el contrato podía salir con lo que venía puesto. Solo se
     * ponen solos cuando no hay nada que elegir: la empresa (solo GPS) y la
     * custodia (solo depósito al deudor).
     */
    public string $garantiaContrato = '';   // '' (sin elegir) | gps | sin_gps | custodia

    public string $destinoContrato = ''; // '' (sin elegir) | propio | tercero | gerente

    /** Clave del modelo RESUELTO ('' = falta elegir o la combinación no existe en el área). */
    public string $modeloContrato = '';

    public ?int $contratoCreditoId = null;

    /**
     * Slots de vehículo según el preset del modelo (1 o 2). Cada slot:
     * vehiculo_id, es_futuro (lo fija el preset, no el usuario) y — solo si
     * es bien futuro — acta/kardex/notario editables.
     */
    public array $contratoVehiculos = [];

    /** Deudores EDITABLES (persona natural), precargados de la ficha. */
    public array $deudores = [];

    public string $buscarCodeudor = '';

    public ?int $codeudorClientId = null;

    /** Nombre del codeudor vinculado (solo para pintar el badge). */
    public string $codeudorNombre = '';

    /** Deudora persona jurídica: editable con defaults de la ficha. */
    public array $empresa = [
        'razon_social' => '', 'ruc' => '', 'partida' => '',
        'oficina_registral' => '', 'correo' => '', 'domicilio' => '',
    ];

    /**
     * Gerente general de la empresa deudora (firma en representación).
     * La clave es 'sexo' — no 'genero' — porque es la que lee
     * GeneradorContrato::deudorJuridico(); con la anterior nunca coincidían
     * y toda gerenta salía IDENTIFICADO/SOLTERO/INSCRITO.
     */
    public array $gerente = [
        // 25/11 (Antony): sexo, nacionalidad y estado civil nacen en blanco y la consulta del
        // documento no los toca; se eligen a mano, o vienen de la ficha si la persona ya está registrada.
        'nombre' => '', 'tipo_documento' => 'DNI', 'dni' => '', 'sexo' => '',
        'nacionalidad' => '', 'ocupacion' => '', 'estado_civil' => '',
        'domicilio' => '', 'banco' => '', 'cuenta' => '',
        // 06/11 (Trello, tarjeta 6): sin domicilio en la ficha, se arma con
        // dirección + ubigeo elegido (DomicilioLegal), como en Nuevo cliente.
        'direccion' => '', 'departamento' => 'Lima', 'provincia' => 'Lima', 'distrito' => '',
    ];

    /**
     * Trello, tarjeta 6 (06/11): el gerente registrado en el alta (representante
     * vigente) va bloqueado —documento y nombre, y el domicilio si lo tiene— y
     * "Cambiar gerente" lo libera para escribir a otro; el anterior queda como
     * historial (persistirEmpresa). Lo bloqueado se vuelve a leer de la ficha al
     * previsualizar y al generar (fijarDatosDeFicha).
     */
    #[Locked]
    public bool $gerenteDeFicha = false;

    #[Locked]
    public bool $domicilioGerenteDeFicha = false;

    /**
     * Trello #138 (13/11/2026): del gerente de la ficha también van bloqueados
     * género, nacionalidad, ocupación y estado civil, cada uno si la ficha lo
     * tiene (si falta, se escribe y queda en la ficha al emitir).
     *
     * @var list<string>
     */
    #[Locked]
    public array $gerenteCamposDeFicha = [];

    /** Campos personales del gerente que se bloquean cuando vienen de la ficha. */
    private const CAMPOS_GERENTE_FICHA = ['sexo', 'nacionalidad', 'ocupacion', 'estado_civil'];

    /**
     * Tercero autorizado a recibir el desembolso (modelos de depósito a tercero).
     * El motivo NO se pide: es el texto fijo de las maestras, que arma
     * GeneradorContrato::motivoTercero() según quién debe (Antony, 21/09: "ese
     * dato no es modificable"). Hasta entonces había un campo editable.
     * El documento es DNI o carné de extranjería ("[DNI O CE]" en las maestras
     * del 18/11/2026).
     */
    public array $tercero = self::TERCERO_VACIO;

    private const TERCERO_VACIO = ['nombre' => '', 'tipo_documento' => 'DNI', 'dni' => '', 'cuenta' => ''];

    /**
     * Campos del gerente / tercero que llenó la consulta de documento — se
     * pintan EN ROJO (convención de la casa: lo de la API se distingue de lo
     * tecleado). También marca lo heredado de una ficha ya registrada.
     *
     * @var array<int, string>
     */
    public array $autoGerente = [];

    /** @var array<int, string> */
    public array $autoTercero = [];

    /** Valor del bien (S/); default: suma del valor en ficha de los vehículos. */
    public string $valorBien = '';

    /** Monto máximo de la garantía; default: cuota × n° de cuotas del cronograma. */
    public string $montoMaximo = '';

    /** Cuota del contrato; default: moda del cronograma (readonly salvo "editar"). */
    public string $cuotaContrato = '';

    public bool $editarCuota = false;

    /** Total real del cronograma (texto de ayuda del monto máximo). */
    public ?float $totalCronograma = null;

    /** Clave de BancosVoucher del banco que menciona la cláusula de constancia. */
    public string $bancoDesembolso = '';

    /** Fecha del contrato (Y-m-d del input date; $datos la lleva d/m/Y). */
    public string $fechaContrato = '';

    public string $clausulasAdicionales = '';

    public string $htmlPreviewContrato = '';

    // ── Estado del modal "Generar Anexo 2" (constancia de entrega — FASE 3) ──

    public ?int $anexo2CreditoId = null;

    /** Clave de BancosVoucher::BANCOS del banco del voucher. */
    public string $anexo2Banco = '';

    /** Clave de BancosVoucher::MODALIDADES (solo los combos válidos del banco). */
    public string $anexo2Modalidad = '';

    /**
     * Transcripción LITERAL del voucher: lo que dice en pantalla, en su orden.
     * Es el cuerpo de la constancia (15/09) — antes eran N campos etiquetados
     * y el documento salía distinto al que el área firma. Los campos del
     * catálogo quedan como recordatorio de qué NO debe faltar.
     */
    public string $anexo2Transcripcion = '';

    /** Monto del voucher: cuadra la constancia contra el importe del crédito. */
    public string $anexo2Monto = '';

    /**
     * Comisión que el banco cobró por la operación, tal como la leyó la lectura
     * (24/11). Solo cuenta donde el banco la descuenta del propio depósito
     * (Caja Huancayo a otra plaza): ahí el cuadre es monto − comisión.
     */
    public string $anexo2Comision = '';

    /**
     * Dudas que la lectura automática declaró sobre su propia transcripción
     * ("no distingo si es 0 u 8 y por qué"). Se muestran para que el operador
     * mire justo ahí: en un documento que se firma, saber dónde dudar vale
     * más que un acierto silencioso.
     */
    public string $anexo2Dudas = '';

    /**
     * Beneficiario tal como lo leyó la lectura automática (18/09): se coteja
     * con el nombre del cliente y se avisa si no parece él. No va al documento.
     */
    public string $anexo2Beneficiario = '';

    /** Fecha del documento (Y-m-d del input date; $datos la lleva d/m/Y). */
    public string $fechaAnexo2 = '';

    /** Foto del comprobante bancario (upload temporal de Livewire, opcional). */
    public $comprobante = null;

    /**
     * Obs. 5.1 del Área Legal (29/09): el desembolso pudo salir en DOS
     * operaciones (p. ej. BCP + Compartamos). El segundo voucher tiene sus
     * propios campos —misma lectura automática— y entre los dos montos deben
     * sumar el importe del crédito. El contrato no cambia: sigue citando el
     * banco del desembolso elegido al emitirlo.
     */
    public bool $anexo2DosVouchers = false;

    public string $anexo2Banco2 = '';

    public string $anexo2Modalidad2 = '';

    public string $anexo2Transcripcion2 = '';

    public string $anexo2Monto2 = '';

    public string $anexo2Comision2 = '';

    public string $anexo2Dudas2 = '';

    public string $anexo2Beneficiario2 = '';

    public $comprobante2 = null;

    public string $htmlPreviewAnexo2 = '';

    protected function rules(): array
    {
        return [
            'creditoId' => 'required|integer',
            'vehiculoId' => 'nullable|integer',
            'valorVehiculo' => 'nullable|numeric|min:0',
            'anexoVehiculos' => 'array',
            'anexoVehiculos.*' => 'integer',
            'anexoValores.*' => 'nullable|numeric|min:0',
            'fechaDoc' => 'required|date|before_or_equal:today',
        ];
    }

    protected function messages(): array
    {
        return [
            'creditoId.required' => 'Selecciona el crédito del documento.',
            'valorVehiculo.numeric' => 'El valor del vehículo debe ser un número.',
            'valorVehiculo.min' => 'El valor del vehículo no puede ser negativo.',
            'fechaDoc.required' => 'Indica la fecha del documento.',
            'fechaDoc.date' => 'La fecha del documento no es válida.',
            'fechaDoc.before_or_equal' => 'La fecha del documento no puede ser futura.',
        ];
    }

    /** true cuando se renderiza dentro de una pestaña (sin cabecera ni card propios). */
    public bool $embebido = false;

    public function mount(int $id, bool $embebido = false, ?int $prestamo = null): void
    {
        $this->embebido = $embebido;
        $this->prestamo = $prestamo;
        $client = Client::findOrFail($id);

        // Analista (scope-propio): solo SUS clientes
        abort_if(
            (auth()->user()?->can('clientes.scope-propio') ?? false)
            && (int) $client->asesor_id !== (int) auth()->id(),
            403, 'Este cliente no pertenece a tu cartera.'
        );

        $this->clientId = $id;
    }

    /** Abre el modal del Anexo 1 con los selects precargados. */
    /**
     * Anexo 1 (18/09): los codeudores —los copropietarios de los vehículos
     * que se anexan— salen en el documento con su columna, como el maestro.
     * Este interruptor los deja fuera cuando el área no los quiere.
     */
    public bool $anexoSinCodeudores = false;

    /**
     * 25/09: los anulados se OCULTAN por defecto (emitir, anular y volver a
     * emitir es el uso normal, y la lista se llenaba de tachados). No se
     * borran: son la constancia de lo entregado y consumen correlativo.
     */
    public bool $verAnulados = false;

    public function abrirModalAnexo1(): void
    {
        $creditos = $this->creditosActivos();
        $vehiculos = $this->vehiculosCliente();

        // Obs. 1.1 del Área Legal (02/10): se preselecciona el crédito "vigente"
        // (desde el 06/11, el creado hoy sin contrato); si no hay, solo cuando hay uno.
        $vigente = collect($this->creditosConEstado())->firstWhere('estado', 'vigente');
        $this->creditoId = $vigente['credit']->id ?? ($creditos->count() === 1 ? $creditos->first()->id : null);
        // Se preseleccionan todos: lo habitual es anexar la garantía completa;
        // desmarcar es más rápido que buscar y marcar uno por uno.
        $this->anexoVehiculos = $vehiculos->pluck('id')->all();
        $this->anexoValores = $vehiculos
            ->mapWithKeys(fn ($v) => [$v->id => $v->valor !== null ? number_format((float) $v->valor, 2, '.', '') : ''])
            ->all();
        $this->fechaDoc = now()->format('Y-m-d');
        $this->anexoSinCodeudores = false;
        $this->htmlPreview = '';
        $this->resetErrorBag();

        $this->dispatch('anexo1-modal-open');
    }

    /** Al cambiar de vehículo se precarga su valor actual (editable). */
    public function updatedVehiculoId(): void
    {
        $this->valorVehiculo = $this->valorDe($this->vehiculoId);
        $this->htmlPreview = '';
    }

    public function updatedAnexoVehiculos(): void
    {
        $this->htmlPreview = '';
    }

    public function updatedAnexoValores(): void
    {
        $this->htmlPreview = '';
    }

    /** Cualquier cambio de datos invalida la vista previa mostrada. */
    public function updatedCreditoId(): void
    {
        $this->htmlPreview = '';
    }

    public function updatedFechaDoc(): void
    {
        $this->htmlPreview = '';
    }

    public function updatedValorVehiculo(): void
    {
        $this->htmlPreview = '';
    }

    public function updatedAnexoSinCodeudores(): void
    {
        $this->htmlPreview = '';
    }

    public function previsualizar(): void
    {
        $this->validate();

        [$client, $credit, $vehiculo] = $this->datosSeleccionados();
        if (! $credit) {
            return;
        }

        try {
            $this->htmlPreview = app(GeneradorAnexo1::class)
                ->previsualizar($client, $credit, $vehiculo, $this->overrides($vehiculo));
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar la vista previa: '.$e->getMessage()]);
        }
    }

    public function generar(): void
    {
        $this->validate();

        [$client, $credit, $vehiculo] = $this->datosSeleccionados();
        if (! $credit) {
            return;
        }

        try {
            $doc = app(GeneradorAnexo1::class)
                ->generar($client, $credit, $vehiculo, $this->overrides($vehiculo));

            $this->htmlPreview = '';
            $this->dispatch('anexo1-modal-close');
            $this->dispatch('successAlert', ['message' => "Anexo 1 v{$doc->version} generado."]);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar el documento: '.$e->getMessage()]);
        }
    }

    // ═══ Declaraciones juradas de propiedad y de publicidad (30/10/2026) ═══
    // Agregado 01 del Área Legal. Todo sale del contrato ya emitido del crédito
    // (GeneradorDeclaracion): aquí solo se elige el crédito y, si el contrato tiene
    // dos vehículos, la placa (una declaración por vehículo).

    /** 'djprop' (propiedad) o 'djpubli' (publicidad): el modal sirve para las dos. */
    public string $djTipo = 'djprop';

    public ?int $djCreditoId = null;

    public string $djPlaca = '';

    public string $djPreview = '';

    public function abrirModalDeclaracion(string $tipo): void
    {
        abort_unless(isset(GeneradorDeclaracion::TIPOS[$tipo]), 404);

        $this->djTipo = $tipo;
        // El crédito con contrato más reciente es el que se está trabajando.
        $this->djCreditoId = $this->creditosConContrato()->first()?->id;
        $this->djPlaca = $this->placasDeclaracion()[0] ?? '';
        $this->djPreview = '';
        $this->resetErrorBag();

        $this->dispatch('declaracion-modal-open');
    }

    public function updatedDjCreditoId(): void
    {
        $this->djPlaca = $this->placasDeclaracion()[0] ?? '';
        $this->djPreview = '';
    }

    public function updatedDjPlaca(): void
    {
        $this->djPreview = '';
    }

    public function previsualizarDeclaracion(): void
    {
        $credit = $this->creditoDeclaracion();
        if (! $credit) {
            return;
        }

        try {
            $this->djPreview = GeneradorDeclaracion::previsualizar(
                Client::findOrFail($this->clientId), $credit, $this->djTipo, $this->djPlaca ?: null
            );
        } catch (InvalidArgumentException $e) {
            $this->dispatch('errorAlert', ['message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar la vista previa: '.$e->getMessage()]);
        }
    }

    public function generarDeclaracion(): void
    {
        $credit = $this->creditoDeclaracion();
        if (! $credit) {
            return;
        }

        try {
            // El Audit lo registra el propio servicio (patrón de los generadores).
            $doc = GeneradorDeclaracion::generar(
                Client::findOrFail($this->clientId), $credit, $this->djTipo, $this->djPlaca ?: null
            );

            $this->djPreview = '';
            $this->dispatch('declaracion-modal-close');
            $this->dispatch('successAlert', ['message' => GeneradorDeclaracion::TIPOS[$this->djTipo]." v{$doc->version} generada."]);
        } catch (InvalidArgumentException $e) {
            $this->dispatch('errorAlert', ['message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar el documento: '.$e->getMessage()]);
        }
    }

    /** El crédito elegido, siempre que sea de este cliente y tenga contrato emitido. */
    private function creditoDeclaracion(): ?Credit
    {
        $credit = $this->creditosConContrato()->firstWhere('id', $this->djCreditoId);
        if (! $credit) {
            $this->addError('djCreditoId', 'Elige un crédito que ya tenga contrato.');
        }

        return $credit;
    }

    /** Créditos del cliente con contrato emitido, el más reciente primero. */
    private function creditosConContrato(): Collection
    {
        $ids = DocumentoCliente::where('client_id', $this->clientId)
            ->where('tipo', 'contrato')->where('estado', 'emitido')
            ->pluck('credit_id');

        return Credit::where('client_id', $this->clientId)->whereIn('id', $ids)->orderByDesc('id')->get();
    }

    /** @return list<string> */
    private function placasDeclaracion(): array
    {
        $credit = $this->djCreditoId ? Credit::where('client_id', $this->clientId)->find($this->djCreditoId) : null;

        return $credit ? GeneradorDeclaracion::placasDe(Client::findOrFail($this->clientId), $credit) : [];
    }

    /** Solo la empresa con dos vehículos elige placa: la persona natural los declara juntos (tarjeta 2, 06/11). */
    private function djEligePlaca(): bool
    {
        $credit = $this->djCreditoId ? Credit::where('client_id', $this->clientId)->find($this->djCreditoId) : null;

        return $credit !== null && GeneradorDeclaracion::eligePlaca(Client::findOrFail($this->clientId), $credit);
    }

    // ═══ SIGM: correo, resúmenes y registro de la inscripción (30/10/2026) ═══
    // Agregado 03 del Área Legal (GeneradorSigm). Los textos salen del contrato emitido del
    // crédito; lo único que se guarda es la inscripción (formulario, folio y fecha).

    public ?int $sigmCreditoId = null;

    public string $sigmFormulario = '';

    public string $sigmFolio = '';

    public string $sigmFecha = '';

    /**
     * Trello #137, punto 4 (13/11/2026): la captura del "Formulario de constitución" del SIGM, pegada
     * (Ctrl+V), arrastrada o elegida. Solo se lee para llenar formulario, folio y fecha; no se guarda.
     */
    public $sigmImagen = null;

    /** Lo que la persona debe revisar tras leer la imagen (dudas, datos que faltan, otro deudor). */
    public string $sigmAvisoLectura = '';

    /** 30/10: se abre desde el botón SIGM de cada crédito en la tabla ($creditId); sin él, el más reciente. */
    public function abrirModalSigm(?int $creditId = null): void
    {
        $conContrato = $this->creditosConContrato();
        $this->sigmCreditoId = ($creditId !== null ? $conContrato->firstWhere('id', $creditId)?->id : null)
            ?? $conContrato->first()?->id;
        $this->cargarRegistroSigm();
        $this->dispatch('sigm-modal-open');
    }

    public function updatedSigmCreditoId(): void
    {
        $this->cargarRegistroSigm();
    }

    public function guardarRegistroSigm(): void
    {
        $credit = $this->creditoSigm();
        if (! $credit) {
            return;
        }
        $this->sigmFormulario = trim($this->sigmFormulario);
        $this->sigmFolio = preg_replace('/\s+/', '', $this->sigmFolio);
        $actual = GeneradorSigm::constitucionDe($credit);
        if ($actual && $this->edicionBloqueada($actual)) {
            return;
        }

        $this->validate([
            // Mismos formatos que el formulario de avisos del Área Legal (Legal\Garantias\AvisoModal).
            'sigmFormulario' => ['required', 'regex:/^\d{4}-\d{1,7}$/', Rule::unique('sigm_avisos', 'nro_formulario')->ignore($actual?->id)],
            'sigmFolio' => ['required', 'regex:/^\d{1,25}$/', Rule::unique('sigm_avisos', 'folio')->ignore($actual?->id)],
            'sigmFecha' => ['required', 'date', 'before_or_equal:today'],
        ], [
            'sigmFormulario.required' => 'Escribe el N° de formulario.',
            'sigmFormulario.regex' => 'El N° de formulario va como en el SIGM: 2026-905021.',
            'sigmFormulario.unique' => 'Ese N° de formulario ya está registrado en otro crédito.',
            'sigmFolio.required' => 'Escribe el N° de folio electrónico.',
            'sigmFolio.regex' => 'El folio electrónico son solo números, como 20261027002239830.',
            'sigmFolio.unique' => 'Ese folio ya está registrado en otro crédito.',
            'sigmFecha.required' => 'Indica la fecha de constitución.',
            'sigmFecha.before_or_equal' => 'La fecha de constitución no puede ser futura.',
        ]);

        try {
            GeneradorSigm::registrar(Client::findOrFail($this->clientId), $credit, $this->sigmFormulario, $this->sigmFolio, $this->sigmFecha);
            $this->sigmAvisoLectura = '';
            $this->dispatch('successAlert', ['message' => $actual ? 'Constitución SIGM corregida.' : 'Constitución SIGM registrada.']);
        } catch (InvalidArgumentException $e) {
            $this->dispatch('errorAlert', ['message' => $e->getMessage()]);
        }
    }

    public function quitarRegistroSigm(): void
    {
        $credit = $this->creditoSigm();
        $actual = $credit ? GeneradorSigm::constitucionDe($credit) : null;
        if (! $actual || $this->eliminacionBloqueada($actual)) {
            return;
        }

        GeneradorSigm::quitarRegistro($credit);
        $this->cargarRegistroSigm();
        $this->dispatch('successAlert', ['message' => 'Se quitó la inscripción SIGM registrada.']);
    }

    /** La imagen llegó por cualquiera de los tres caminos: se valida y se lee sola, como el voucher del Anexo 2. */
    public function updatedSigmImagen(): void
    {
        try {
            $this->validateOnly('sigmImagen', ['sigmImagen' => ['required', 'image', 'max:5120']], [
                'sigmImagen.image' => 'Pega una imagen (captura del formulario), no otro tipo de archivo.',
                'sigmImagen.max' => 'La imagen pesa más de 5 MB: recorta la captura al formulario.',
            ]);
        } catch (ValidationException $e) {
            $this->sigmImagen = null;

            throw $e;
        }

        // Como en el voucher: la lectura corre dentro del ciclo de subida; si algo inesperado
        // revienta, se avisa y los datos se escriben a mano.
        try {
            $this->leerFormularioSigm();
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo leer el formulario: escribe los datos a mano.']);
        } finally {
            $this->sigmImagen = null;
        }
    }

    /**
     * Llena formulario, folio y fecha con lo leído para que la persona los REVISE y registre: la
     * lectura puede equivocarse, así que nunca registra sola.
     */
    private function leerFormularioSigm(): void
    {
        if (! config('services.anthropic.habilitado')) {
            $this->dispatch('errorAlert', ['message' => 'La lectura automática no está configurada: escribe los datos a mano.']);

            return;
        }
        $credit = $this->creditoSigm();
        if (! $credit || ! $this->sigmImagen) {
            return;
        }
        $actual = GeneradorSigm::constitucionDe($credit);
        if ($actual && $this->edicionBloqueada($actual, 'leerFormularioSigm')) {
            return;
        }

        try {
            $leido = app(LectorDeFormularioSigm::class)->leer((string) $this->sigmImagen->getRealPath());
        } catch (FormularioSigmIlegible $e) {
            $this->dispatch('errorAlert', ['message' => $e->getMessage().' Escribe los datos a mano.']);

            return;
        }

        if (! $leido['esConstitucion']) {
            $this->sigmAvisoLectura = '';
            $this->dispatch('errorAlert', ['message' => 'La imagen no parece un "Formulario de constitución" del SIGM (¿es de cancelación o de otro trámite?). No se llenó nada.']);

            return;
        }

        foreach (['formulario' => 'sigmFormulario', 'folio' => 'sigmFolio', 'fecha' => 'sigmFecha'] as $dato => $campo) {
            if ($leido[$dato] !== '') {
                $this->{$campo} = $leido[$dato];
            }
        }
        $this->resetErrorBag(['sigmFormulario', 'sigmFolio', 'sigmFecha']);

        $avisos = [];
        $faltan = array_keys(array_filter(['N° de formulario' => $leido['formulario'], 'folio' => $leido['folio'], 'fecha' => $leido['fecha']], fn ($v) => $v === ''));
        if ($faltan) {
            $avisos[] = 'No se leyó: '.implode(', ', $faltan).'. Escríbelo a mano.';
        }
        // El deudor de la imagen debe ser el del contrato: pegar el formulario de otro cliente es el error caro.
        $delContrato = $this->documentosDelContrato($credit);
        if ($leido['documentos'] && $delContrato && ! array_intersect($leido['documentos'], $delContrato)) {
            $avisos[] = 'El documento del deudor en la imagen ('.implode(', ', $leido['documentos']).') no coincide con el de este contrato ('.implode(', ', $delContrato).'): ¿es el formulario de otro cliente?';
        }
        if ($leido['dudas'] !== '') {
            $avisos[] = 'Dudas de la lectura: '.$leido['dudas'];
        }
        $this->sigmAvisoLectura = implode(' ', $avisos);

        Audit::log("Leyó el formulario de constitución SIGM del crédito #{$credit->id} con {$leido['modelo']}: formulario "
            .($leido['formulario'] ?: '—').', folio '.($leido['folio'] ?: '—').', fecha '.($leido['fecha'] ?: '—'));
        $this->dispatch('successAlert', ['message' => 'Datos leídos del formulario. Revísalos y pulsa "'.($actual ? 'Guardar corrección' : 'Registrar constitución').'".']);
    }

    /** @return list<string> DNI/RUC de los deudores del contrato emitido del crédito. */
    private function documentosDelContrato(Credit $credit): array
    {
        try {
            $deudores = GeneradorSigm::contexto(Client::findOrFail($this->clientId), $credit)['contrato']->snapshot['deudores'] ?? [];
        } catch (InvalidArgumentException) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (array $d) => preg_replace('/\D+/', '', (string) (($d['ruc'] ?? null) ?: ($d['dni'] ?? ''))),
            $deudores
        )));
    }

    private function cargarRegistroSigm(): void
    {
        $this->sigmAvisoLectura = '';
        $credit = $this->sigmCreditoId ? $this->creditosConContrato()->firstWhere('id', $this->sigmCreditoId) : null;
        $aviso = $credit ? GeneradorSigm::constitucionDe($credit) : null;
        $this->sigmFormulario = (string) ($aviso?->nro_formulario ?? '');
        $this->sigmFolio = (string) ($aviso?->folio ?? '');
        $this->sigmFecha = $aviso?->fecha_presentacion?->format('Y-m-d') ?? '';
        $this->resetErrorBag();
    }

    private function creditoSigm(): ?Credit
    {
        $credit = $this->creditosConContrato()->firstWhere('id', $this->sigmCreditoId);
        if (! $credit) {
            $this->addError('sigmCreditoId', 'Elige un crédito que ya tenga contrato.');
        }

        return $credit;
    }

    /**
     * Lo que muestra el modal para el crédito elegido: correo, resumen, registro y cancelación.
     *
     * @return array<string, mixed>|null
     */
    private function datosSigm(): ?array
    {
        $credit = $this->sigmCreditoId ? $this->creditosConContrato()->firstWhere('id', $this->sigmCreditoId) : null;
        if (! $credit) {
            return null;
        }

        try {
            $ctx = GeneradorSigm::contexto(Client::findOrFail($this->clientId), $credit);
        } catch (InvalidArgumentException $e) {
            return ['error' => $e->getMessage()];
        }
        $registro = GeneradorSigm::constitucionDe($credit);

        return [
            'error' => null,
            'placas' => $ctx['placas'],
            'correo' => $ctx['sinCorreo'] === null ? GeneradorSigm::correo($ctx) : null,
            'sinCorreo' => $ctx['sinCorreo'],
            'resumen' => $ctx['sinResumen'] === null ? GeneradorSigm::resumen($ctx) : null,
            'sinResumen' => $ctx['sinResumen'],
            'registro' => $registro,
            // Trello #137 (13/11): registrada, solo se corrige o quita el mismo día; luego, solo el director.
            // El servidor ya lo rechazaba (edicionBloqueada); ahora la pantalla también lo muestra bloqueado.
            'registroBloqueado' => $registro ? HorarioEliminacion::motivoBloqueo($registro, accion: 'modificar') : null,
            'cancelacion' => $registro && $ctx['sinCancelacion'] === null ? GeneradorSigm::cancelacion($ctx, $registro) : null,
            'sinCancelacion' => $ctx['sinCancelacion'] ?? ($registro ? null : 'Primero registra la inscripción de la constitución (pestaña Registro).'),
        ];
    }

    // ═══ Contrato de garantía mobiliaria (FASE 2) ═══

    /**
     * Abre el modal del contrato con deudor, fecha y montos precargados.
     * Garantía y destino del depósito quedan en blanco, para elegirlos.
     */
    public function abrirModalContrato(): void
    {
        $client = Client::findOrFail($this->clientId);
        $creditos = $this->creditosActivos();

        $this->modeloContrato = '';
        $this->garantiaContrato = '';
        $this->destinoContrato = '';
        $this->contratoCreditoId = $creditos->count() === 1 ? $creditos->first()->id : null;
        $this->contratoVehiculos = [];
        $this->deudores = [$this->deudorDesdeFicha($client)];
        $this->buscarCodeudor = '';
        $this->codeudorClientId = null;
        $this->codeudorNombre = '';

        // Copropietario registrado en algún vehículo del cliente → se precarga
        // como codeudor y el selector pasa a ofrecer los modelos de DOS
        // deudores (a.3.x / b.3.x). Se puede quitar a mano en el wizard.
        $copropietario = $client->vehiculos()->noVendidos()
            ->with('copropietarios')->get()
            ->flatMap(fn ($v) => $v->copropietarios)
            ->unique('id')
            ->first();
        if ($copropietario !== null) {
            $this->codeudorClientId = $copropietario->id;
            $this->codeudorNombre = $copropietario->fullName();
            $this->deudores[1] = $this->deudorDesdeFicha($copropietario);
        }

        // Persona jurídica: precarga desde client_empresas + representante
        // vigente (tramo D) — antes se retipeaba todo en cada contrato.
        $fichaEmpresa = $client->empresa;
        $vigente = $fichaEmpresa?->representanteVigente;
        $this->empresa = [
            'razon_social' => '', 'ruc' => '', 'correo' => '', 'domicilio' => '',
            'partida' => (string) ($fichaEmpresa->partida_registral ?? ''),
            'oficina_registral' => (string) ($fichaEmpresa->oficina_registral ?? ''),
        ];
        $this->gerente = [
            'nombre' => (string) ($vigente->nombre ?? ''),
            'tipo_documento' => (string) (($vigente->tipo_documento ?? null) ?: 'DNI'),
            'dni' => (string) ($vigente->documento ?? ''),
            // Sin representante registrado quedan en blanco, para elegirlos (25/11).
            'sexo' => in_array($vigente?->sexo, ['M', 'F'], true) ? (string) $vigente->sexo : '',
            'nacionalidad' => (string) ($vigente->nacionalidad ?? ''),
            'ocupacion' => (string) ($vigente->ocupacion ?? ''),
            'estado_civil' => (string) ($vigente->estado_civil ?? ''),
            'domicilio' => (string) ($vigente->domicilio ?? ''),
            // Banco y cuenta personal (solo a.4.1): por desembolso, no de la
            // ficha — no se precargan ni se persisten.
            'banco' => '', 'cuenta' => '',
            'direccion' => '', 'departamento' => 'Lima', 'provincia' => 'Lima', 'distrito' => '',
        ];
        $this->gerenteDeFicha = filled($vigente?->documento) && filled($vigente?->nombre);
        $this->domicilioGerenteDeFicha = $this->gerenteDeFicha && filled($vigente?->domicilio);
        $this->gerenteCamposDeFicha = $this->gerenteDeFicha
            ? array_values(array_filter(self::CAMPOS_GERENTE_FICHA, fn (string $campo) => filled($vigente?->{$campo})))
            : [];
        $this->fijarDatosDeFicha();
        $this->tercero = self::TERCERO_VACIO;
        $this->valorBien = '';
        $this->bancoDesembolso = '';
        $this->fechaContrato = now()->format('Y-m-d');
        $this->clausulasAdicionales = '';
        $this->htmlPreviewContrato = '';
        $this->autoGerente = [];
        $this->autoTercero = [];
        $this->resetErrorBag();

        // Arranca con UN vehículo (autoseleccionado si el cliente tiene uno
        // solo) y el modelo se resuelve desde las decisiones.
        $vehiculos = $this->vehiculosCliente();
        $slot = $this->slotVacio();
        $slot['vehiculo_id'] = $vehiculos->count() === 1 ? $vehiculos->first()->id : null;
        $this->contratoVehiculos = [$slot];
        $this->resolverModeloContrato();

        $this->recalcularMontosContrato();

        $this->dispatch('contrato-modal-open');
    }

    /** Cambiar de modelo rearma las secciones condicionales del wizard. */
    public function updatedModeloContrato(): void
    {
        $this->sincronizarSeccionesModelo();
    }

    public function updatedContratoCreditoId(): void
    {
        $this->recalcularMontosContrato();
    }

    /**
     * Al elegir vehículos se precarga el valor del bien (suma de las fichas).
     *
     * 19/11/2026: con DOS vehículos Livewire 4 no siempre avisa campo por
     * campo. Si en un mismo pedido cambian los dos (la fecha y el número del
     * kárdex son wire:model.blur y viajan juntos con el siguiente clic), manda
     * `contratoVehiculos` ENTERO y $clave llega vacía; un vehículo entero
     * llegaría como '0' o '1'. Entonces no se sabe qué cambió y se rehace
     * todo: sin esto el modelo y el valor quedaban como antes del cambio.
     */
    public function updatedContratoVehiculos($valor, $clave): void
    {
        $clave = (string) $clave;
        $enBloque = self::vehiculosEnBloque('contratoVehiculos'.($clave === '' ? '' : '.'.$clave));

        if ($enBloque || str_ends_with($clave, 'vehiculo_id')) {
            $this->valorBien = $this->sumaValorVehiculos();
        }
        // El toggle presente/futuro cambia la combinación → se re-resuelve el
        // modelo (y se normaliza el orden: en el mixto el vehículo 1 es el futuro).
        if ($enBloque || str_ends_with($clave, 'es_futuro')) {
            $this->resolverModeloContrato();
        }
    }

    /** ¿La actualización trae `contratoVehiculos` entero, o un vehículo entero, en vez de un campo? */
    private static function vehiculosEnBloque(string $nombre): bool
    {
        return preg_match('/^contratoVehiculos(\.\d+)?$/', $nombre) === 1;
    }

    /**
     * Al salir de la custodia el destino vuelve a quedar en blanco: ahí lo
     * había puesto el sistema (la custodia solo existe con depósito al
     * deudor), no la persona.
     */
    public function updatingGarantiaContrato(mixed $nueva): void
    {
        if ($this->garantiaContrato === 'custodia' && $nueva !== 'custodia') {
            $this->destinoContrato = '';
        }
    }

    public function updatedGarantiaContrato(): void
    {
        $this->resolverModeloContrato();
    }

    public function updatedDestinoContrato(): void
    {
        $this->resolverModeloContrato();
    }

    /** Segundo vehículo en garantía (las maestras admiten máximo dos). */
    public function agregarVehiculoContrato(): void
    {
        if (count($this->contratoVehiculos) >= 2) {
            return;
        }
        $this->contratoVehiculos[] = $this->slotVacio();
        $this->resolverModeloContrato();
    }

    public function quitarVehiculoContrato(int $i): void
    {
        if (count($this->contratoVehiculos) <= 1) {
            return;
        }
        unset($this->contratoVehiculos[$i]);
        $this->contratoVehiculos = array_values($this->contratoVehiculos);
        $this->resolverModeloContrato();
    }

    /** @return array<string, mixed> */
    private function slotVacio(): array
    {
        return [
            'vehiculo_id' => null, 'es_futuro' => false, 'fecha_acta' => '',
            // kardex: el valor completo "0373-2026" (como lo imprime la maestra);
            // kardex_num: solo el número que teclea el asesor (obs. 3.2, el año va fijo).
            // notario: uno del catálogo (Notarios::LISTA) u OTRO; notario_otro: el texto en ese caso.
            'kardex' => '', 'kardex_num' => '', 'notario' => '', 'notario_otro' => '',
        ];
    }

    /**
     * Obs. 3.2 del Área Legal (29/09): el asesor teclea solo el NÚMERO del
     * kardex y el año va fijo; el valor completo sigue siendo "número-año"
     * ("0373-2026"), que es como lo imprime la maestra a.1.4 y los goldens.
     */
    private function sincronizarKardex(int $i): void
    {
        if (! isset($this->contratoVehiculos[$i])) {
            return;
        }
        $slot = $this->contratoVehiculos[$i];
        $num = preg_replace('/\D+/', '', (string) ($slot['kardex_num'] ?? ''));
        $this->contratoVehiculos[$i]['kardex'] = $num === '' ? '' : $num.'-'.self::anioKardex($slot);
    }

    /** Año del kardex: el de la fecha del acta si está puesta; si no, el de hoy. */
    public static function anioKardex(array $slot): string
    {
        $fecha = trim((string) ($slot['fecha_acta'] ?? ''));

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? substr($fecha, 0, 4) : now()->format('Y');
    }

    /** Número de un kardex guardado "0373-2026" (precarga del campo del número). */
    private static function numeroDeKardex(string $kardex): string
    {
        return preg_match('/^(\d+)-\d{4}$/', trim($kardex), $m) ? $m[1] : '';
    }

    /**
     * Deduce el modelo desde las decisiones y aplica las restricciones del
     * catálogo (las combinaciones que NO existen en las maestras se corrigen
     * a la más cercana en vez de dejar al asesor en un callejón):
     *  - empresa: solo GPS y destino propio|gerente; desde el 18/11/2026
     *    (a.4.2 – a.4.5.1) admite dos vehículos y bienes futuros;
     *  - custodia: un bien presente y depósito propio;
     *  - sin GPS: no existen bienes futuros;
     *  - tercero: donde el catálogo lo tenga (puedeTercero) — con GPS y un
     *    deudor vale con cualquier combinación de bienes (a.1.2.1 – a.2.5.1);
     *    con dos deudores o sin GPS, solo con UN bien presente;
     *  - mixto: el vehículo 1 es SIEMPRE el futuro (maestra a.x.5).
     *
     * Con la garantía o el destino sin elegir no hay modelo: el resolvedor
     * leería la garantía en blanco como «sin GPS».
     */
    private function resolverModeloContrato(): void
    {
        $client = Client::find($this->clientId);
        $esEmpresa = (bool) $client?->esPersonaJuridica();

        if ($esEmpresa) {
            $this->garantiaContrato = 'gps';
            if (! in_array($this->destinoContrato, ['', 'propio', 'gerente'], true)) {
                $this->destinoContrato = 'propio';
            }
        }

        if ($this->garantiaContrato === 'custodia') {
            $this->contratoVehiculos = array_slice(array_values($this->contratoVehiculos), 0, 1);
            $this->destinoContrato = 'propio';
        }

        if ($this->garantiaContrato !== 'gps') {
            foreach ($this->contratoVehiculos as $i => $slot) {
                $this->contratoVehiculos[$i]['es_futuro'] = false;
            }
        }

        if ($this->contratoVehiculos === []) {
            $this->contratoVehiculos = [$this->slotVacio()];
        }

        // Mixto: reordenar para que el futuro sea el vehículo 1.
        if (count($this->contratoVehiculos) === 2) {
            [$a, $b] = array_values($this->contratoVehiculos);
            if (! $a['es_futuro'] && $b['es_futuro']) {
                $this->contratoVehiculos = [$b, $a];
            }
        }

        $bienes = $this->bienesContrato();
        $personas = $esEmpresa ? 'empresa' : ($this->codeudorClientId !== null ? 2 : 1);

        // El depósito a tercero solo donde el área tiene modelo para esa combinación.
        if ($this->destinoContrato === 'tercero' && ! $this->puedeTercero($client)) {
            $this->destinoContrato = 'propio';
        }

        $this->modeloContrato = $this->decisionesPorElegir() !== ''
            ? ''
            : (ModelosContrato::resolver(
                $personas, $client?->sexo, $this->garantiaContrato, $bienes, $this->destinoContrato
            ) ?? '');

        $this->valorBien = $this->sumaValorVehiculos();
        $this->resetErrorBag();
    }

    /**
     * 'bienes' del catálogo según los vehículos elegidos: uno o dos, y cuántos
     * son bien futuro (presente | futuro | 2presentes | 2futuros | futuro_presente).
     */
    private function bienesContrato(): string
    {
        $futuros = count(array_filter($this->contratoVehiculos, fn ($s) => ! empty($s['es_futuro'])));

        return count($this->contratoVehiculos) === 2
            ? ($futuros === 2 ? '2futuros' : ($futuros === 1 ? 'futuro_presente' : '2presentes'))
            : ($futuros === 1 ? 'futuro' : 'presente');
    }

    /**
     * ¿Existe el modelo de depósito a tercero para lo que hay elegido? Lo dice
     * el catálogo, no una regla aparte: así una maestra nueva abre la opción
     * sola. La empresa no tiene tercero: su variante es la cuenta del gerente.
     */
    private function puedeTercero(?Client $client): bool
    {
        if ($client === null || $client->esPersonaJuridica()) {
            return false;
        }

        // Sin garantía elegida todavía, el tercero se ofrece si alguna de las
        // garantías que lo admiten tiene modelo (la custodia nunca lo tiene).
        $garantias = $this->garantiaContrato === '' ? ['gps', 'sin_gps'] : [$this->garantiaContrato];

        foreach ($garantias as $garantia) {
            $modelo = ModelosContrato::resolver(
                $this->codeudorClientId !== null ? 2 : 1,
                $client->sexo,
                $garantia,
                $this->bienesContrato(),
                'tercero',
            );
            if ($modelo !== null) {
                return true;
            }
        }

        return false;
    }

    /** Lo que falta elegir de las dos decisiones que nacen en blanco ('' = nada): para el aviso y el error. */
    private function decisionesPorElegir(): string
    {
        return match (true) {
            $this->garantiaContrato === '' && $this->destinoContrato === '' => 'la garantía y el destino del depósito',
            $this->garantiaContrato === '' => 'la garantía',
            $this->destinoContrato === '' => 'el destino del depósito',
            default => '',
        };
    }

    /** Cualquier cambio de datos del contrato invalida su vista previa. */
    public function updated($name): void
    {
        // Obs. 3.2: el kardex se arma solo (número tecleado + año del acta).
        if (preg_match('/^contratoVehiculos\.(\d+)\.(kardex_num|fecha_acta)$/', (string) $name, $m)) {
            $this->sincronizarKardex((int) $m[1]);
        } elseif (self::vehiculosEnBloque((string) $name)) {
            // Llegaron los vehículos en bloque (ver updatedContratoVehiculos): el
            // número pudo cambiar en cualquiera, así que se arma el de todos. Era
            // el "Falta el kárdex del vehículo 1 | …2" con los dos kárdex escritos.
            foreach (array_keys($this->contratoVehiculos) as $i) {
                $this->sincronizarKardex((int) $i);
            }
        }

        $raiz = explode('.', (string) $name)[0];
        $propsContrato = [
            'modeloContrato', 'contratoCreditoId', 'contratoVehiculos', 'deudores',
            'empresa', 'gerente', 'tercero', 'valorBien', 'montoMaximo',
            'cuotaContrato', 'bancoDesembolso', 'fechaContrato', 'clausulasAdicionales',
        ];
        if (in_array($raiz, $propsContrato, true)) {
            $this->htmlPreviewContrato = '';
        }

        // Ídem para el Anexo 2 (el comprobante no invalida: la previa nunca lo incluye)
        $propsAnexo2 = ['anexo2CreditoId', 'anexo2Banco', 'anexo2Modalidad', 'anexo2Transcripcion', 'anexo2Monto', 'fechaAnexo2',
            'anexo2DosVouchers', 'anexo2Banco2', 'anexo2Modalidad2', 'anexo2Transcripcion2', 'anexo2Monto2'];
        if (in_array($raiz, $propsAnexo2, true)) {
            $this->htmlPreviewAnexo2 = '';
        }
    }

    /** Vincula el codeudor buscado y precarga sus campos editables. */
    /**
     * Consulta el documento del GERENTE: primero la ficha local (si la
     * persona ya está registrada, ocupación, sexo, estado civil,
     * nacionalidad y domicilio se HEREDAN del cliente), y si no, el
     * endpoint de DNI/CE — del que se toman el nombre y el domicilio. Sexo y
     * estado civil ya no se toman de la consulta (25/11): se eligen a mano.
     * Todo lo llenado se pinta en rojo (autoGerente).
     */
    public function consultarDocGerente(Factiliza $api): void
    {
        if ($this->gerenteDeFicha) {
            return; // bloqueado: es el del alta (tarjeta 6); "Cambiar gerente" lo libera
        }
        $doc = trim((string) $this->gerente['dni']);
        if ($doc === '') {
            $this->dispatch('errorAlert', ['message' => 'Escribe el documento del gerente antes de consultar.']);

            return;
        }

        $this->autoGerente = [];

        $ficha = Client::where('documento', $doc)->first();
        if ($ficha !== null) {
            $this->gerente['nombre'] = mb_strtoupper($ficha->fullName());
            // Lo que la ficha no tiene queda en blanco, para elegirlo.
            $this->gerente['sexo'] = in_array($ficha->sexo, ['M', 'F'], true) ? $ficha->sexo : '';
            $this->gerente['nacionalidad'] = filled($ficha->nacionalidad) ? Nacionalidades::normalizar($ficha->nacionalidad) : '';
            $this->gerente['ocupacion'] = mb_strtoupper(trim((string) ($ficha->ocupacion ?? '')));
            $estadoCivil = mb_strtoupper(trim((string) ($ficha->estado_civil ?? '')));
            $this->gerente['estado_civil'] = isset(self::ESTADOS_CIVILES[$estadoCivil]) ? $estadoCivil : '';
            $this->ubicarDomicilioGerente($ficha->direccion, $ficha->distrito, $ficha->provincia, $ficha->departamento);
            $this->autoGerente = ['nombre', 'ocupacion', 'direccion', 'distrito', 'provincia', 'departamento',
                ...array_filter(['sexo', 'nacionalidad', 'estado_civil'], fn (string $campo) => $this->gerente[$campo] !== '')];
            $this->dispatch('successAlert', ['message' => "Gerente heredado de la ficha de {$ficha->fullName()}. Verifica los datos."]);

            return;
        }

        $r = ($this->gerente['tipo_documento'] ?? 'DNI') === 'CE' ? $api->cee($doc) : $api->dni($doc);
        if (! $r['ok']) {
            $this->dispatch('errorAlert', ['message' => $r['error'].' Puedes completar los datos a mano.']);

            return;
        }

        $nombre = trim(implode(' ', array_filter([
            $r['data']['nombre'] ?? '', $r['data']['apellido_pat'] ?? '', $r['data']['apellido_mat'] ?? '',
        ])));
        if ($nombre !== '') {
            $this->gerente['nombre'] = mb_strtoupper($nombre);
            $this->autoGerente[] = 'nombre';
        }
        if (filled($r['data']['direccion'] ?? null)) {
            $this->ubicarDomicilioGerente($r['data']['direccion'], $r['data']['distrito'] ?? null, $r['data']['provincia'] ?? null, $r['data']['departamento'] ?? null);
            array_push($this->autoGerente, 'direccion', 'distrito', 'provincia', 'departamento');
        }
        $this->dispatch('successAlert', ['message' => 'Datos del gerente cargados desde la consulta. Verifica y completa lo que falte.']);
    }

    /** Domicilio del gerente en dirección + ubigeo del catálogo (tarjeta 6); la provincia arrastra su departamento. */
    private function ubicarDomicilioGerente(?string $direccion, ?string $distrito, ?string $provincia, ?string $departamento): void
    {
        [$departamento, $provincia] = Ubigeo::buscarProvincia($provincia) ?? [$departamento ?: 'Lima', $provincia ?: 'Lima'];
        $this->gerente = Ubigeo::encadenar(array_merge($this->gerente, [
            'direccion' => trim((string) $direccion), 'distrito' => (string) $distrito,
            'provincia' => $provincia, 'departamento' => $departamento, 'domicilio' => '',
        ]));
    }

    /** Cascada Departamento → Provincia → Distrito del domicilio del gerente (tarjeta 6). */
    public function updatedGerente(mixed $valor, ?string $clave = null): void
    {
        if (in_array($clave, ['departamento', 'provincia'], true)) {
            $this->gerente = Ubigeo::encadenar($this->gerente, $clave);
        }
    }

    /** Libera al gerente bloqueado para escribir a otro: el poder cambió de titular (tarjeta 6). */
    public function cambiarGerente(): void
    {
        $this->gerenteDeFicha = false;
        $this->domicilioGerenteDeFicha = false;
        $this->gerenteCamposDeFicha = [];
        $this->gerente = array_merge($this->gerente, [
            'nombre' => '', 'tipo_documento' => 'DNI', 'dni' => '', 'domicilio' => '',
            'direccion' => '', 'departamento' => 'Lima', 'provincia' => 'Lima', 'distrito' => '',
            // 25/11: es otra persona; sexo, nacionalidad y estado civil no se heredan del gerente anterior.
            'sexo' => '', 'nacionalidad' => '', 'estado_civil' => '',
        ]);
        $this->autoGerente = [];
        $this->htmlPreviewContrato = '';
        $this->resetErrorBag();
    }

    /**
     * Trello, tarjeta 6 (06/11): lo bloqueado sale de la ficha y no del
     * formulario. Razón social, RUC, correo y domicilio de la empresa, de la
     * ficha del cliente (lo que se corrige en Datos; la ficha de empresa solo si
     * el cliente no lo tiene); documento, nombre y domicilio del gerente, de su
     * representante vigente. Sin domicilio de la ficha, el del gerente se arma
     * con su dirección y el ubigeo elegido.
     */
    private function fijarDatosDeFicha(): void
    {
        $client = Client::find($this->clientId);
        if ($client === null) {
            return;
        }
        $fichaEmpresa = $client->empresa;
        $this->empresa['razon_social'] = mb_strtoupper($client->fullName());
        $this->empresa['ruc'] = trim((string) $client->documento);
        $this->empresa['correo'] = $this->correoFicha($client) ?: (string) ($fichaEmpresa->correo ?? '');
        $this->empresa['domicilio'] = $this->domicilioDe($client) ?: (string) ($fichaEmpresa->domicilio ?? '');

        $vigente = $fichaEmpresa?->representanteVigente;
        if ($this->gerenteDeFicha && $vigente !== null) {
            $this->gerente['nombre'] = (string) $vigente->nombre;
            $this->gerente['tipo_documento'] = (string) ($vigente->tipo_documento ?: 'DNI');
            $this->gerente['dni'] = (string) $vigente->documento;
            if ($this->domicilioGerenteDeFicha) {
                $this->gerente['domicilio'] = (string) $vigente->domicilio;
            }
            foreach ($this->gerenteCamposDeFicha as $campo) {
                $this->gerente[$campo] = $campo === 'sexo'
                    ? ($vigente->sexo === 'F' ? 'F' : 'M')
                    : (string) $vigente->{$campo};
            }
        }
        if (! $this->domicilioGerenteDeFicha && filled($this->gerente['direccion'] ?? null)) {
            $this->gerente['domicilio'] = DomicilioLegal::armar(
                $this->gerente['direccion'], $this->gerente['distrito'] ?? null,
                $this->gerente['provincia'] ?? null, $this->gerente['departamento'] ?? null,
            );
        }
    }

    /**
     * Consulta el documento del TERCERO autorizado: ficha local primero,
     * RENIEC (DNI) o Migraciones (CE) después. Solo llena el nombre (lo demás
     * del tercero es de la operación, no de la persona).
     */
    public function consultarDocTercero(Factiliza $api): void
    {
        $doc = trim((string) $this->tercero['dni']);
        if ($doc === '') {
            $this->dispatch('errorAlert', ['message' => 'Escribe el documento del tercero antes de consultar.']);

            return;
        }

        $this->autoTercero = [];

        $ficha = Client::where('documento', $doc)->first();
        if ($ficha !== null) {
            $this->tercero['nombre'] = mb_strtoupper($ficha->fullName());
            $this->autoTercero = ['nombre'];
            $this->dispatch('successAlert', ['message' => 'Nombre del tercero heredado de su ficha.']);

            return;
        }

        $r = ($this->tercero['tipo_documento'] ?? 'DNI') === 'CE' ? $api->cee($doc) : $api->dni($doc);
        if (! $r['ok']) {
            $this->dispatch('errorAlert', ['message' => $r['error'].' Puedes completar el nombre a mano.']);

            return;
        }

        $nombre = trim(implode(' ', array_filter([
            $r['data']['nombre'] ?? '', $r['data']['apellido_pat'] ?? '', $r['data']['apellido_mat'] ?? '',
        ])));
        if ($nombre !== '') {
            $this->tercero['nombre'] = mb_strtoupper($nombre);
            $this->autoTercero = ['nombre'];
        }
        $this->dispatch('successAlert', ['message' => 'Nombre del tercero cargado desde la consulta.']);
    }

    public function seleccionarCodeudorContrato(int $id): void
    {
        if ($id === $this->clientId) {
            $this->dispatch('errorAlert', ['message' => 'El codeudor no puede ser el mismo deudor del contrato.']);

            return;
        }

        $codeudor = Client::active()->find($id);
        if (! $codeudor) {
            $this->dispatch('errorAlert', ['message' => 'El codeudor seleccionado no está activo.']);

            return;
        }

        $this->codeudorClientId = $codeudor->id;
        $this->codeudorNombre = $codeudor->fullName();
        $this->deudores[1] = $this->deudorDesdeFicha($codeudor);
        $this->buscarCodeudor = '';
        $this->resolverModeloContrato();
        $this->htmlPreviewContrato = '';
        $this->resetErrorBag();
    }

    public function quitarCodeudorContrato(): void
    {
        $this->codeudorClientId = null;
        $this->codeudorNombre = '';
        $this->buscarCodeudor = '';
        unset($this->deudores[1]);
        $this->htmlPreviewContrato = '';
        // Sin codeudor cambia 'personas' → el modelo se re-resuelve.
        $this->resolverModeloContrato();
    }

    public function previsualizarContrato(): void
    {
        $this->fijarDatosDeFicha();
        $this->validate($this->reglasContrato(), $this->mensajesContrato());

        $seleccion = $this->seleccionContrato();
        if (! $seleccion) {
            return;
        }
        [$client, $credit, $vehiculoIds] = $seleccion;

        try {
            $this->htmlPreviewContrato = GeneradorContrato::previsualizar(
                $client, $credit, $vehiculoIds, $this->modeloContrato, $this->datosContrato()
            );
        } catch (\Throwable $e) {
            $this->htmlPreviewContrato = '';
            $this->dispatch('errorAlert', ['message' => $this->mensajeDeExcepcion($e, 'No se pudo generar la vista previa')]);
        }
    }

    public function generarContrato(): void
    {
        $this->fijarDatosDeFicha();
        $this->validate($this->reglasContrato(), $this->mensajesContrato());

        $seleccion = $this->seleccionContrato();
        if (! $seleccion) {
            return;
        }
        [$client, $credit, $vehiculoIds] = $seleccion;

        try {
            // El Audit del contrato lo registra el propio servicio (patrón del generador).
            $doc = GeneradorContrato::generar(
                $client, $credit, $vehiculoIds, $this->modeloContrato, $this->datosContrato()
            );

            // Persona jurídica: lo tipeado queda en la ficha de la empresa
            // para que el siguiente contrato precargue en vez de retipear.
            $this->persistirEmpresa($client);

            $this->htmlPreviewContrato = '';
            $this->dispatch('contrato-modal-close');
            $this->dispatch('successAlert', ['message' => "Contrato v{$doc->version} generado."]);
        } catch (\Throwable $e) {
            $this->dispatch('errorAlert', ['message' => $this->mensajeDeExcepcion($e, 'No se pudo generar el contrato')]);
        }
    }

    /**
     * Upsert de client_empresas + empresa_representantes tras emitir un
     * contrato de persona jurídica (tramo D).
     *
     * Si el gerente tecleado es OTRA persona (documento distinto), el
     * vigente anterior se marca vigente=false y se crea el nuevo: el poder
     * cambió de titular y el historial queda auditable. Si es la misma
     * persona, se actualizan sus datos en la misma fila.
     */
    private function persistirEmpresa(Client $client): void
    {
        $preset = $this->presetNormalizado();
        if (($preset['personas'] ?? null) !== 'empresa') {
            return;
        }

        $empresa = ClientEmpresa::updateOrCreate(
            ['client_id' => $client->id],
            [
                'partida_registral' => trim((string) $this->empresa['partida']) ?: null,
                'oficina_registral' => trim((string) $this->empresa['oficina_registral']) ?: null,
                'domicilio' => trim((string) $this->empresa['domicilio']) ?: null,
                'correo' => trim((string) $this->empresa['correo']) ?: null,
            ],
        );

        $documento = trim((string) $this->gerente['dni']);
        if ($documento === '') {
            return;
        }

        $datos = [
            'nombre' => mb_strtoupper(trim((string) $this->gerente['nombre'])),
            'documento' => $documento,
            'sexo' => ($this->gerente['sexo'] ?? 'M') === 'F' ? 'F' : 'M',
            'nacionalidad' => Nacionalidades::normalizar($this->gerente['nacionalidad'] ?? null),
            'ocupacion' => trim((string) $this->gerente['ocupacion']) ?: null,
            'estado_civil' => trim((string) $this->gerente['estado_civil']) ?: null,
            'domicilio' => trim((string) $this->gerente['domicilio']) ?: null,
            'vigente' => true,
        ];

        $vigente = $empresa->representanteVigente;
        if ($vigente !== null && $vigente->documento === $documento) {
            $vigente->update($datos);

            return;
        }

        $nuevo = $empresa->representantes()->make($datos);
        if ($vigente === null) {
            $nuevo->save();

            return;
        }

        // Cambio de titular del poder: lo narra la fila manual de abajo, así que
        // el cierre del anterior y el alta del nuevo van sin fila automática.
        $vigente->sinAuditoriaAutomatica(fn () => $vigente->update(['vigente' => false]));
        $nuevo->sinAuditoriaAutomatica(fn () => $nuevo->save());
        Audit::log("Cambio de representante legal de {$client->fullName()}: {$vigente->nombre} → {$datos['nombre']}", $client);
    }

    /** Nombre "humano" de un modelo para la lista (fallback: la clave tal cual). */
    public function nombreModelo(string $clave): string
    {
        try {
            return ModelosContrato::get($clave)['nombre'] ?? $clave;
        } catch (\Throwable) {
            return $clave;
        }
    }

    // ═══ Anexo 2 — Constancia de entrega del monto (FASE 3) ═══

    /** Abre el modal del Anexo 2 con el crédito y la fecha precargados. */
    public function abrirModalAnexo2(): void
    {
        $creditos = $this->creditosActivos();

        // 18/09: se precarga SIEMPRE un crédito — el activo más reciente que
        // aún no tiene Anexo 2 y, si todos lo tienen, el más reciente. Antes
        // solo se precargaba cuando el cliente tenía exactamente uno.
        $conAnexo2 = DocumentoCliente::where('client_id', $this->clientId)
            ->where('tipo', 'anexo2')->where('estado', '!=', 'anulado')
            ->pluck('credit_id')->map(fn ($id) => (int) $id)->all();
        $this->anexo2CreditoId = $creditos->first(fn ($c) => ! in_array((int) $c->id, $conAnexo2, true))?->id
            ?? $creditos->first()?->id;
        $this->anexo2Banco = '';
        $this->anexo2Modalidad = '';
        $this->anexo2Transcripcion = '';
        $this->anexo2Monto = '';
        $this->anexo2Comision = '';
        $this->anexo2Dudas = '';
        $this->anexo2Beneficiario = '';
        $this->fechaAnexo2 = now()->format('Y-m-d');
        $this->comprobante = null;
        $this->anexo2DosVouchers = false;
        $this->limpiarSegundoVoucherAnexo2();
        $this->htmlPreviewAnexo2 = '';
        $this->resetErrorBag();

        $this->dispatch('anexo2-modal-open');
    }

    /** Obs. 5.1: abre el bloque del segundo voucher (dos operaciones). */
    public function agregarSegundoVoucherAnexo2(): void
    {
        $this->anexo2DosVouchers = true;
        $this->htmlPreviewAnexo2 = '';
    }

    /** Cierra el bloque del segundo voucher y descarta lo que tuviera. */
    public function quitarSegundoVoucherAnexo2(): void
    {
        $this->anexo2DosVouchers = false;
        $this->limpiarSegundoVoucherAnexo2();
        $this->htmlPreviewAnexo2 = '';
        $this->resetErrorBag();
    }

    private function limpiarSegundoVoucherAnexo2(): void
    {
        $this->anexo2Banco2 = '';
        $this->anexo2Modalidad2 = '';
        $this->anexo2Transcripcion2 = '';
        $this->anexo2Monto2 = '';
        $this->anexo2Comision2 = '';
        $this->anexo2Dudas2 = '';
        $this->anexo2Beneficiario2 = '';
        $this->comprobante2 = null;
    }

    /** Segundo voucher: misma validación y misma lectura automática que el primero. */
    public function updatedComprobante2(): void
    {
        try {
            $this->validateOnly('comprobante2', $this->reglasAnexo2(), $this->mensajesAnexo2());
        } catch (ValidationException $e) {
            $this->comprobante2 = null;

            throw $e;
        }

        if (! $this->comprobante2 || ! config('services.anthropic.habilitado')) {
            return;
        }

        try {
            $this->leerVoucher(2);
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'La foto se subió, pero no se pudo leer automáticamente. Transcríbela a mano.']);
        }
    }

    /**
     * Al cambiar de crédito se limpia el monto: el que había pertenecía al
     * crédito anterior y dejarlo daría un cotejo falso contra el nuevo.
     */
    public function updatedAnexo2CreditoId(): void
    {
        $this->limpiarMontoAnexo2();
    }

    /**
     * Valida la imagen apenas se sube; si no pasa, se descarta el archivo.
     * 18/09: si pasa y la lectura automática está configurada, lee sola. La
     * foto llega por el selector, arrastrada o pegada (Ctrl+V): los tres
     * caminos terminan aquí.
     */
    public function updatedComprobante(): void
    {
        try {
            $this->validateOnly('comprobante', $this->reglasAnexo2(), $this->mensajesAnexo2());
        } catch (ValidationException $e) {
            $this->comprobante = null;

            throw $e;
        }

        if (! $this->comprobante || ! config('services.anthropic.habilitado')) {
            return;
        }

        // La lectura corre DENTRO del ciclo de subida: si reventara con algo
        // que no sea VoucherIlegible (un fallo de base al auditar, por
        // ejemplo), la excepción abortaría la subida y el modal quedaría con
        // el indicador de carga pegado. La foto ya está subida y sirve: el
        // operador transcribe a mano, como sin API.
        try {
            $this->leerVoucher();
        } catch (\Throwable $e) {
            report($e);
            $this->dispatch('errorAlert', ['message' => 'La foto se subió, pero no se pudo leer automáticamente. Transcríbela a mano.']);
        }
    }

    /** Vista previa SIN imagen (imagen_path null → recuadro placeholder). */
    public function previsualizarAnexo2(): void
    {
        $this->validate($this->reglasAnexo2(), $this->mensajesAnexo2());

        $seleccion = $this->seleccionAnexo2();
        if (! $seleccion) {
            return;
        }
        [$client, $credit] = $seleccion;

        try {
            $this->htmlPreviewAnexo2 = GeneradorAnexo2::previsualizar($client, $credit, $this->datosAnexo2(null));
        } catch (InvalidArgumentException $e) {
            // Campos requeridos faltantes o monto que no cuadra con el desembolso
            $this->htmlPreviewAnexo2 = '';
            $this->dispatch('errorAlert', ['message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->htmlPreviewAnexo2 = '';
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar la vista previa: '.$e->getMessage()]);
        }
    }

    public function generarAnexo2(): void
    {
        $this->validate($this->reglasAnexo2(), $this->mensajesAnexo2());

        $seleccion = $this->seleccionAnexo2();
        if (! $seleccion) {
            return;
        }
        [$client, $credit] = $seleccion;

        $path = null;
        $path2 = null;

        try {
            if ($this->comprobante) {
                $path = $this->comprobante->store("documentos/cliente-{$this->clientId}", 'public');
            }
            if ($this->anexo2DosVouchers && $this->comprobante2) {
                $path2 = $this->comprobante2->store("documentos/cliente-{$this->clientId}", 'public');
            }

            // El Audit del Anexo 2 lo registra el propio servicio (patrón del generador).
            $doc = GeneradorAnexo2::generar($client, $credit, $this->datosAnexo2($path, $path2));

            $this->comprobante = null;
            $this->comprobante2 = null;
            $this->htmlPreviewAnexo2 = '';
            $this->dispatch('anexo2-modal-close');
            $this->dispatch('successAlert', ['message' => "Anexo 2 v{$doc->version} generado."]);
        } catch (InvalidArgumentException $e) {
            $this->limpiarComprobanteFallido($path);
            $this->limpiarComprobanteFallido($path2);
            $this->dispatch('errorAlert', ['message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->limpiarComprobanteFallido($path);
            $this->limpiarComprobanteFallido($path2);
            report($e);
            $this->dispatch('errorAlert', ['message' => 'No se pudo generar el documento: '.$e->getMessage()]);
        }
    }

    /** Client + Credit activo del cliente + combo banco×modalidad, validados. */
    private function seleccionAnexo2(): ?array
    {
        $client = Client::findOrFail($this->clientId);

        $credit = Credit::activo()
            ->where('client_id', $this->clientId)
            ->find($this->anexo2CreditoId);
        if (! $credit) {
            $this->dispatch('errorAlert', ['message' => 'El crédito seleccionado no es un crédito activo del cliente.']);

            return null;
        }

        if (! BancosVoucher::esComboValido($this->anexo2Banco, $this->anexo2Modalidad)) {
            // 21/09: el banco y la modalidad ya no se eligen a mano; los
            // identifica la lectura del voucher. Sin ellos no hay formato.
            $this->dispatch('errorAlert', ['message' => 'La lectura no identificó el banco y la modalidad del voucher: sube una foto más nítida o léelo de nuevo.']);

            return null;
        }

        if ($this->anexo2DosVouchers && ! BancosVoucher::esComboValido($this->anexo2Banco2, $this->anexo2Modalidad2)) {
            $this->dispatch('errorAlert', ['message' => 'La lectura no identificó el banco y la modalidad del voucher 2: sube una foto más nítida o léelo de nuevo.']);

            return null;
        }

        return [$client, $credit];
    }

    /** $datos con el contrato de claves que espera GeneradorAnexo2. */
    private function datosAnexo2(?string $imagenPath, ?string $imagenPath2 = null): array
    {
        $vouchers = [[
            'banco' => $this->anexo2Banco,
            'modalidad' => $this->anexo2Modalidad,
            'transcripcion' => trim($this->anexo2Transcripcion),
            'monto' => trim($this->anexo2Monto),
            'comision' => trim($this->anexo2Comision),
            'imagen_path' => $imagenPath,
        ]];
        if ($this->anexo2DosVouchers) {
            $vouchers[] = [
                'banco' => $this->anexo2Banco2,
                'modalidad' => $this->anexo2Modalidad2,
                'transcripcion' => trim($this->anexo2Transcripcion2),
                'monto' => trim($this->anexo2Monto2),
                'comision' => trim($this->anexo2Comision2),
                'imagen_path' => $imagenPath2,
            ];
        }

        // El primero también en primer nivel (contrato de claves de siempre).
        return $vouchers[0] + [
            'vouchers' => $vouchers,
            'fecha' => Carbon::parse($this->fechaAnexo2)->format('d/m/Y'),
        ];
    }

    /**
     * Lee la foto del voucher y rellena la transcripción para que el operador
     * la CONFIRME. Nunca genera nada por sí sola: la lectura puede equivocarse
     * y esto va a un documento que se firma. Si falla, se transcribe a mano
     * como siempre — la pantalla sigue sirviendo sin la API.
     */
    public function leerVoucher(int $n = 1): void
    {
        // $n = 2 lee el segundo voucher (obs. 5.1): mismos pasos, campos con sufijo "2".
        $s = $n === 2 ? '2' : '';
        $archivo = $n === 2 ? $this->comprobante2 : $this->comprobante;

        if (! config('services.anthropic.habilitado')) {
            $this->dispatch('errorAlert', ['message' => 'La lectura automática no está configurada.']);

            return;
        }

        if (! $archivo) {
            $this->dispatch('errorAlert', ['message' => 'Sube primero la foto del voucher.']);

            return;
        }

        // 21/09: banco y modalidad los identifica SIEMPRE la lectura (los
        // selectores se quitaron); no viaja pista alguna, así "Leer de nuevo"
        // siempre puede corregir una identificación anterior.
        try {
            $leido = app(LectorDeVoucher::class)->leer((string) $archivo->getRealPath(), '', '');
        } catch (VoucherIlegible $e) {
            $this->dispatch('errorAlert', ['message' => $e->getMessage().' Transcríbelo a mano.']);

            return;
        }

        // La previa que hubiera en pantalla ya no corresponde a estos datos:
        // se descarta para que nadie confirme mirando un documento viejo.
        $this->htmlPreviewAnexo2 = '';

        // Con "DETALLES:" delante (15/09, pedido del área): así lo que se ve en
        // el formulario es literalmente lo que sale impreso. La plantilla no lo
        // duplica — si ya viene, lo quita antes de poner el suyo en negrita.
        $this->{'anexo2Transcripcion'.$s} = 'DETALLES: '.mb_strtoupper($leido['transcripcion']);
        $this->{'anexo2Dudas'.$s} = $leido['dudas'];
        $this->{'anexo2Beneficiario'.$s} = trim((string) ($leido['beneficiario'] ?? ''));
        if ($leido['monto'] !== '') {
            $this->{'anexo2Monto'.$s} = $leido['monto'];
        }
        // La comisión va con ESTA lectura: releer un voucher que no la trae la borra.
        $this->{'anexo2Comision'.$s} = trim((string) ($leido['comision'] ?? ''));

        $bancoLeido = (string) ($leido['banco'] ?? '');
        $modalidadLeida = (string) ($leido['modalidad'] ?? '');
        // Lo que identificó la lectura manda (el banco aunque la modalidad
        // no); si no identificó nada, queda vacío y el aviso pide otra foto.
        $banco = array_key_exists($bancoLeido, BancosVoucher::BANCOS) ? $bancoLeido : '';
        $modalidad = BancosVoucher::esComboValido($bancoLeido, $modalidadLeida) ? $modalidadLeida : '';
        $this->{'anexo2Banco'.$s} = $banco;
        $this->{'anexo2Modalidad'.$s} = $modalidad;
        $formatoOk = BancosVoucher::esComboValido($banco, $modalidad);

        Audit::log('Leyó el voucher'.($n === 2 ? ' 2' : '')." del Anexo 2 con {$leido['modelo']} (crédito #{$this->anexo2CreditoId})"
            .($formatoOk ? ': '.BancosVoucher::titulo($banco, $modalidad) : ': formato no identificado'));

        $formato = $formatoOk ? BancosVoucher::titulo($banco, $modalidad) : null;
        $this->dispatch('successAlert', ['message' => match (true) {
            $formato === null && $banco !== '' => 'Voucher leído: reconocí el banco pero no la modalidad. Sube una foto más nítida o léelo de nuevo.',
            $formato === null => 'Voucher leído, pero no reconocí el banco y la modalidad: sube una foto más nítida o léelo de nuevo.',
            $leido['dudas'] !== '' => "Voucher leído ({$formato}), con dudas señaladas. Revísalas antes de generar.",
            default => "Voucher leído ({$formato}). Revísalo antes de generar.",
        }]);
    }

    /**
     * 18/09: el monto YA NO se precarga con el importe del crédito.
     *
     * Venía relleno con el importe, y al agregar el cotejo en pantalla el
     * check verde "Coincide con el desembolso" aparecía al abrir el modal,
     * comparando el importe consigo mismo: invitaba a no revisar justo el
     * dato que cuadra la constancia. Ahora el campo arranca vacío y solo lo
     * llena la lectura del voucher o el operador, así que el cotejo (y la
     * validación al generar) verifican algo de verdad. La referencia sigue a
     * la vista: "Debe coincidir con el desembolso: S/ X".
     */
    private function limpiarMontoAnexo2(): void
    {
        $this->anexo2Monto = '';
        $this->anexo2Comision = '';
    }

    /** Importe del crédito activo elegido en el modal del Anexo 2 (null si no hay). */
    private function importeCreditoAnexo2(): ?float
    {
        if (! $this->anexo2CreditoId) {
            return null;
        }

        $credit = Credit::activo()
            ->where('client_id', $this->clientId)
            ->find($this->anexo2CreditoId);

        return $credit ? round((float) $credit->importe, 2) : null;
    }

    /**
     * Cotejos automáticos del voucher leído (18/09), para verlos ANTES de
     * generar: el monto contra el importe desembolsado del crédito y el
     * beneficiario contra el nombre del cliente. null = no hay con qué
     * cotejar todavía; true/false = coincide / no coincide.
     *
     * El beneficiario se compara por apellidos y nombres en común, sin tildes
     * ni mayúsculas: "Laurente Lliuyacc Adonis H." coincide con "LAURENTE
     * LLIUYACC ADONIS HUGO" aunque la app del banco abrevie el segundo nombre.
     * La validación dura sigue siendo la del generador (monto == importe).
     *
     * @return array{monto: ?bool, beneficiario: ?bool, suma?: ?float, comision?: float, neto?: float, porComision?: bool}
     */
    private function chequeosAnexo2(Client $client): array
    {
        // Mismo parser y misma tolerancia que la validación al generar
        // (GeneradorAnexo2::validar): así el aviso en pantalla y el bloqueo
        // real nunca se contradicen ("12.000,00" y "12,000.00" valen igual).
        $importe = $this->importeCreditoAnexo2();
        // Obs. 5.1: con dos vouchers lo que cuadra es la SUMA de los dos montos.
        $vouchers = [['banco' => $this->anexo2Banco, 'modalidad' => $this->anexo2Modalidad, 'monto' => trim($this->anexo2Monto), 'comision' => trim($this->anexo2Comision)]];
        if ($this->anexo2DosVouchers) {
            $vouchers[] = ['banco' => $this->anexo2Banco2, 'modalidad' => $this->anexo2Modalidad2, 'monto' => trim($this->anexo2Monto2), 'comision' => trim($this->anexo2Comision2)];
        }
        $montoOk = null;
        $cuadre = null;
        if ($importe !== null && ! in_array('', array_column($vouchers, 'monto'), true)) {
            // 24/11: donde el banco descuenta su comisión del depósito, cuadra el monto menos la comisión.
            $cuadre = GeneradorAnexo2::cuadre($vouchers, $importe);
            $montoOk = $cuadre['cuadra'] ?? false;
        }

        return ['monto' => $montoOk, 'beneficiario' => $this->beneficiarioCuadra($client)]
            + ($this->anexo2DosVouchers ? ['suma' => $cuadre['suma'] ?? null] : [])
            + (($cuadre['comision'] ?? 0) > 0 ? ['comision' => $cuadre['comision'], 'neto' => $cuadre['neto'], 'porComision' => $cuadre['porComision']] : []);
    }

    /**
     * ¿El beneficiario que leyó el voucher parece ser este cliente?
     * null = no hay con qué comparar (sin lectura, o deudor empresa).
     *
     * Los bancos escriben el nombre de mil formas: abrevian ("LAURENTE
     * LLIUYACC ADONIS H."), invierten el orden o enmascaran ("RO*** QUISPE").
     * Se comparan palabras de 3+ letras sin tildes, aceptando como
     * coincidencia un prefijo enmascarado o abreviado que calce con alguna
     * palabra del nombre.
     *
     * Es un AVISO, no un bloqueo: lo que decide sigue siendo la revisión
     * humana antes de generar. Por eso importa que no dé rojos legítimos —
     * un aviso que se equivoca seguido enseña a ignorarlo.
     */
    private function beneficiarioCuadra(Client $client): ?bool
    {
        if (trim($this->anexo2Beneficiario) === '') {
            return null;
        }

        // Empresa (RUC): el desembolso suele ir a la cuenta del gerente o de un
        // tercero autorizado, así que cotejar por nombre solo daría rojos que
        // no significan nada.
        if (mb_strtoupper(trim((string) $client->tipo_documento)) === 'RUC') {
            return null;
        }

        $trozos = fn (string $s) => array_values(array_filter(
            preg_split('/[^A-Z0-9*]+/', mb_strtoupper(Str::ascii($s))) ?: [],
            fn ($p) => $p !== ''
        ));

        $delCliente = array_values(array_filter($trozos($client->fullName()), fn ($p) => mb_strlen($p) >= 3));
        if ($delCliente === []) {
            return null;
        }

        $comunes = 0;
        foreach ($trozos($this->anexo2Beneficiario) as $t) {
            $prefijo = rtrim($t, '*');
            if ($prefijo === '' || mb_strlen($prefijo) < 2) {
                continue;   // "H." o "*" solos no dicen nada
            }
            foreach ($delCliente as $p) {
                // Palabra igual, o prefijo (enmascarado/abreviado) que calza.
                if ($p === $prefijo || ($prefijo !== $t && str_starts_with($p, $prefijo))) {
                    $comunes++;
                    break;
                }
            }
        }

        // Dos palabras en común (típicamente los dos apellidos) alcanzan; si el
        // cliente tiene una sola palabra larga, esa.
        return $comunes >= min(2, count($delCliente));
    }

    /** Borra el comprobante ya guardado cuando la generación falló después. */
    private function limpiarComprobanteFallido(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    private function reglasAnexo2(): array
    {
        return [
            'anexo2CreditoId' => ['required', 'integer'],
            'anexo2Banco' => ['required', Rule::in(array_keys(BancosVoucher::BANCOS))],
            'anexo2Modalidad' => ['required', Rule::in(array_keys(BancosVoucher::MODALIDADES))],
            'anexo2Transcripcion' => ['required', 'string', 'min:20'],
            'anexo2Monto' => ['required', 'string'],
            'fechaAnexo2' => ['required', 'date', 'before_or_equal:today'],
            'comprobante' => ['nullable', 'image', 'max:4096'],
            // Obs. 5.1: el segundo voucher solo cuenta si está abierto.
            'anexo2Banco2' => [Rule::requiredIf($this->anexo2DosVouchers), 'nullable', Rule::in(array_keys(BancosVoucher::BANCOS))],
            'anexo2Modalidad2' => [Rule::requiredIf($this->anexo2DosVouchers), 'nullable', Rule::in(array_keys(BancosVoucher::MODALIDADES))],
            'anexo2Transcripcion2' => [Rule::requiredIf($this->anexo2DosVouchers), 'nullable', 'string', 'min:20'],
            'anexo2Monto2' => [Rule::requiredIf($this->anexo2DosVouchers), 'nullable', 'string'],
            'comprobante2' => ['nullable', 'image', 'max:4096'],
        ];
    }

    private function mensajesAnexo2(): array
    {
        return [
            'anexo2CreditoId.required' => 'Selecciona el crédito desembolsado.',
            'anexo2Banco.required' => 'Selecciona el banco del voucher.',
            'anexo2Banco.in' => 'Banco no válido.',
            'anexo2Modalidad.required' => 'Selecciona la modalidad de la operación.',
            'anexo2Modalidad.in' => 'Modalidad no válida.',
            'anexo2Transcripcion.required' => 'Transcribe el voucher: es el cuerpo de la constancia.',
            'anexo2Transcripcion.min' => 'La transcripción parece incompleta.',
            'anexo2Monto.required' => 'Indica el monto del voucher.',
            'fechaAnexo2.required' => 'Indica la fecha del documento.',
            'fechaAnexo2.date' => 'La fecha del documento no es válida.',
            'fechaAnexo2.before_or_equal' => 'La fecha del documento no puede ser futura.',
            'comprobante.image' => 'El comprobante debe ser una imagen (JPG, PNG, WEBP…).',
            'comprobante.max' => 'La imagen del comprobante debe pesar máximo 4 MB.',
            'anexo2Banco2.required' => 'La lectura no identificó el banco del voucher 2.',
            'anexo2Banco2.in' => 'Banco del voucher 2 no válido.',
            'anexo2Modalidad2.required' => 'La lectura no identificó la modalidad del voucher 2.',
            'anexo2Modalidad2.in' => 'Modalidad del voucher 2 no válida.',
            'anexo2Transcripcion2.required' => 'Transcribe el voucher 2: también va en la constancia.',
            'anexo2Transcripcion2.min' => 'La transcripción del voucher 2 parece incompleta.',
            'anexo2Monto2.required' => 'Indica el monto del voucher 2.',
            'comprobante2.image' => 'El comprobante 2 debe ser una imagen (JPG, PNG, WEBP…).',
            'comprobante2.max' => 'La imagen del comprobante 2 debe pesar máximo 4 MB.',
        ];
    }

    /**
     * Anula un documento emitido: queda tachado en la lista pero sus
     * descargas siguen disponibles (constancia de lo que se entregó).
     */
    public function anular(int $docId): void
    {
        $doc = DocumentoCliente::where('client_id', $this->clientId)->find($docId);
        if (! $doc || $doc->estado === 'anulado' || $this->eliminacionBloqueada($doc)) {
            return;
        }

        $doc->sinAuditoriaAutomatica(fn () => $doc->update(['estado' => 'anulado']));
        Audit::log("Anuló el documento {$doc->tipoLabel()} v{$doc->version} del crédito #{$doc->credit_id}", $doc);

        $this->dispatch('successAlert', ['message' => "{$doc->tipoLabel()} v{$doc->version} anulado."]);
    }

    /** Client + Credit (activo del cliente) + Vehiculo (del cliente) validados. */
    private function datosSeleccionados(): array
    {
        $client = Client::findOrFail($this->clientId);

        $credit = Credit::activo()
            ->where('client_id', $this->clientId)
            ->find($this->creditoId);
        if (! $credit) {
            $this->dispatch('errorAlert', ['message' => 'El crédito seleccionado no es un crédito activo del cliente.']);

            return [$client, null, null];
        }

        // Anexo 1: 0..N vehículos, todos deben ser del cliente
        $ids = array_values(array_filter(array_map('intval', $this->anexoVehiculos)));
        $vehiculo = $ids === []
            ? collect()
            : Vehiculo::where('client_id', $this->clientId)->noVendidos()->whereIn('id', $ids)->orderBy('id')->get();

        if ($ids !== [] && $vehiculo->count() !== count($ids)) {
            $this->dispatch('errorAlert', ['message' => 'Alguno de los vehículos seleccionados no pertenece al cliente.']);

            return [$client, null, null];
        }

        return [$client, $credit, $vehiculo];
    }

    /** Overrides del generador: 'fecha' en d/m/Y y 'valor_vehiculo' float|null. */
    private function overrides($vehiculo): array
    {
        $valores = [];
        foreach ($this->comoLista($vehiculo) as $v) {
            $tecleado = $this->anexoValores[$v->id] ?? '';
            $valores[$v->id] = $tecleado !== '' ? round((float) $tecleado, 2) : null;
        }

        return [
            'fecha' => Carbon::parse($this->fechaDoc)->format('d/m/Y'),
            'valores_vehiculo' => $valores,
            'sin_codeudores' => $this->anexoSinCodeudores,
        ];
    }

    /** @return iterable<Vehiculo> */
    private function comoLista($vehiculo): iterable
    {
        if ($vehiculo === null) {
            return [];
        }

        return $vehiculo instanceof Vehiculo ? [$vehiculo] : $vehiculo;
    }

    private function creditosActivos()
    {
        return Credit::activo()
            ->where('client_id', $this->clientId)
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Créditos activos con su estado para el color (obs. 1.1 del Área Legal,
     * 29/09, en el Anexo 1; desde el 17/10 también en el Anexo 2, pedido de
     * Antony): 'contratado' = ya tiene contrato (negrita), 'vigente' = creado
     * hoy y sin contrato (amarillo: se le está haciendo el contrato),
     * 'anterior' = el resto sin contrato (rojo).
     *
     * Hasta el 06/11 'vigente' era el más reciente sin contrato aunque fuera
     * viejo (Trello, tarjeta 7: el #28950 de marzo salía en amarillo). "Hoy"
     * es el día en que se registró (created_at), no la fecha del préstamo, que
     * a veces se pone días antes.
     *
     * @return list<array{credit: Credit, estado: string}>
     */
    private function creditosConEstado(): array
    {
        $conContrato = DocumentoCliente::where('client_id', $this->clientId)
            ->where('tipo', 'contrato')->where('estado', '!=', 'anulado')
            ->pluck('credit_id')->map(fn ($id) => (int) $id)->all();

        $lista = [];
        foreach ($this->creditosActivos() as $credit) { // id desc: el primero es el más reciente
            $estado = match (true) {
                in_array((int) $credit->id, $conContrato, true) => 'contratado',
                (bool) $credit->created_at?->isToday() => 'vigente',
                default => 'anterior',
            };
            $lista[] = ['credit' => $credit, 'estado' => $estado];
        }

        return $lista;
    }

    /**
     * Créditos activos para la lista del contrato, con su color (Trello #145, 27/11/2026, Área Legal): en
     * negrita negra los registrados hoy — a los que se les hace el contrato — y en rojo los anteriores, que
     * ya salieron con el suyo. Decide solo el día en que se registró (created_at), como en
     * creditosConEstado(); no mira si el sistema tiene el contrato: los migrados lo tienen en papel. Es otra
     * regla que la de los anexos, donde la negrita es "ya tiene contrato".
     *
     * @return list<array{credit: Credit, clase: string}>
     */
    private function creditosDelContrato(): array
    {
        return $this->creditosActivos()
            ->map(fn (Credit $credit): array => [
                'credit' => $credit,
                'clase' => $credit->created_at?->isToday() ? 'contrato-credito-hoy' : 'contrato-credito-anterior',
            ])
            ->all();
    }

    /**
     * Vehículos elegibles para el contrato: los del titular, los que comparte
     * como copropietario y — con codeudor anexado — también los del codeudor.
     * Es lo que permite emitir a.3.x con el vehículo a nombre del codeudor,
     * que antes se rechazaba con "no pertenece al cliente".
     */
    private function vehiculosCliente()
    {
        $duenos = array_values(array_filter([$this->clientId, $this->codeudorClientId]));

        // 04/12/2026: los vendidos no entran en contratos ni anexos.
        return Vehiculo::noVendidos()->where(function ($q) use ($duenos) {
            $q->whereIn('client_id', $duenos)
                ->orWhereHas('copropietarios', fn ($c) => $c->whereKey($duenos));
        })->orderBy('id')->get()->unique('id')->values();
    }

    /**
     * Codeudores que llevaría el Anexo 1: los copropietarios de los vehículos
     * MARCADOS en el modal. Misma regla que el contrato (copropietario =
     * codeudor), pero acotada a la garantía que realmente se anexa: si se
     * anexa solo el vehículo del titular, el copropietario de otro no aparece.
     *
     * @return Collection<int, Client>
     */
    private function codeudoresDelAnexo1()
    {
        $ids = array_values(array_filter(array_map('intval', $this->anexoVehiculos)));
        if ($ids === []) {
            return collect();
        }

        return Vehiculo::with('copropietarios')->whereIn('id', $ids)->get()
            ->flatMap(fn (Vehiculo $v) => $v->copropietarios)
            ->unique('id')
            ->reject(fn (Client $c) => (int) $c->id === (int) $this->clientId)
            ->values();
    }

    private function valorDe(?int $vehiculoId): string
    {
        $valor = $vehiculoId ? Vehiculo::find($vehiculoId)?->valor : null;

        return $valor !== null ? number_format((float) $valor, 2, '.', '') : '';
    }

    // ─── Helpers del wizard del contrato ────────────────────────────────────

    /** Preset crudo del catálogo (null si la clave no existe o el catálogo falla). */
    private function presetDe(string $clave): ?array
    {
        try {
            $preset = ModelosContrato::get($clave);

            return is_array($preset) ? $preset : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Preset del modelo elegido, normalizado para el wizard: personas
     * (1|2|'empresa'), slots (es_futuro por vehículo), destino
     * (propio|tercero|gerente), gps, custodia y sexo sugerido del deudor.
     */
    private function presetNormalizado(): ?array
    {
        if ($this->modeloContrato === '') {
            return null;
        }

        $preset = $this->presetDe($this->modeloContrato);
        if ($preset === null) {
            return null;
        }

        $destino = mb_strtolower(trim((string) ($preset['destino'] ?? 'propio')));
        $sexo = mb_strtoupper(trim((string) ($preset['sexo'] ?? '')));

        return [
            'nombre' => (string) ($preset['nombre'] ?? $this->modeloContrato),
            'personas' => $this->personasDe($preset),
            'slots' => $this->slotsFuturoDe($preset),
            'destino' => in_array($destino, ['tercero', 'gerente'], true) ? $destino : 'propio',
            'gps' => (bool) ($preset['gps'] ?? str_starts_with($this->modeloContrato, 'a')),
            'custodia' => (bool) ($preset['custodia'] ?? false),
            'sexo' => in_array($sexo, ['M', 'F'], true) ? $sexo : null,
        ];
    }

    /** 1 | 2 | 'empresa' desde el preset (la única variante no numérica es la jurídica). */
    private function personasDe(array $preset): int|string
    {
        $p = $preset['personas'] ?? 1;
        if (is_string($p) && ! is_numeric($p)) {
            return 'empresa';
        }

        return max(1, min(2, (int) $p));
    }

    /** es_futuro por slot de vehículo, desde el mapa del catálogo. */
    private function slotsFuturoDe(array $preset): array
    {
        return ModelosContrato::slots((string) ($preset['bienes'] ?? 'presente'));
    }

    /** Rearma slots de vehículo y deudores según el preset del modelo elegido. */
    private function sincronizarSeccionesModelo(): void
    {
        $preset = $this->presetNormalizado();
        if (! $preset) {
            $this->contratoVehiculos = [];

            return;
        }

        // Modelo fijado directamente (tests / compatibilidad): las decisiones
        // se sincronizan hacia atrás para que la UI quede coherente.
        $this->garantiaContrato = $preset['custodia'] ? 'custodia' : ($preset['gps'] ? 'gps' : 'sin_gps');
        $this->destinoContrato = $preset['destino'];

        // Vehículos: conserva lo ya elegido; autoselecciona si el cliente
        // tiene exactamente los vehículos que pide el modelo.
        $previos = array_values($this->contratoVehiculos);
        $vehiculos = $this->vehiculosCliente()->values();
        $this->contratoVehiculos = [];
        foreach ($preset['slots'] as $i => $esFuturo) {
            $previo = $previos[$i] ?? null;
            $this->contratoVehiculos[] = [
                'vehiculo_id' => $previo['vehiculo_id']
                    ?? ($vehiculos->count() === count($preset['slots']) ? $vehiculos->get($i)?->id : null),
                'es_futuro' => $esFuturo,
                'fecha_acta' => (string) ($previo['fecha_acta'] ?? ''),
                'kardex' => (string) ($previo['kardex'] ?? ''),
                'kardex_num' => (string) ($previo['kardex_num'] ?? self::numeroDeKardex((string) ($previo['kardex'] ?? ''))),
                'notario' => (string) ($previo['notario'] ?? ''),
                'notario_otro' => (string) ($previo['notario_otro'] ?? ''),
            ];
        }
        $this->valorBien = $this->sumaValorVehiculos();

        // Deudores según el modelo
        $client = Client::findOrFail($this->clientId);
        if ($preset['personas'] === 'empresa') {
            if (trim((string) $this->empresa['razon_social']) === '') {
                $this->empresa['razon_social'] = mb_strtoupper($client->fullName());
                $this->empresa['ruc'] = trim((string) $client->documento);
            }
        } else {
            if (! isset($this->deudores[0])) {
                $this->deudores[0] = $this->deudorDesdeFicha($client);
            }
            if ($preset['sexo'] !== null) {
                $this->deudores[0]['sexo'] = $preset['sexo'];
            }
            if ($preset['personas'] === 2) {
                $this->deudores[1] ??= $this->deudorVacio();
            } else {
                unset($this->deudores[1]);
                $this->codeudorClientId = null;
                $this->codeudorNombre = '';
                $this->buscarCodeudor = '';
            }
        }

        $this->resetErrorBag();
    }

    /** Cuota (moda), monto máximo (cuota × n) y total real desde el cronograma. */
    private function recalcularMontosContrato(): void
    {
        $this->cuotaContrato = '';
        $this->montoMaximo = '';
        $this->totalCronograma = null;
        $this->editarCuota = false;

        if (! $this->contratoCreditoId) {
            return;
        }

        $credit = Credit::activo()
            ->where('client_id', $this->clientId)
            ->find($this->contratoCreditoId);
        if (! $credit) {
            return;
        }

        // Cronograma real de credit_installments (sin filas de monto 0)
        $filas = $credit->installments()
            ->orderBy('num_cuota')
            ->get(['num_cuota', 'importe_cuota', 'importe_interes', 'importe_excedente'])
            ->map(fn ($i) => round((float) $i->importe_cuota + (float) $i->importe_interes + (float) $i->importe_excedente, 2))
            ->filter(fn ($m) => $m > 0)
            ->values();

        if ($filas->isEmpty()) {
            return;
        }

        // Cuota = moda (clave STRING: countBy con float trunca a entero)
        $cuota = (float) $filas
            ->countBy(fn ($m) => number_format($m, 2, '.', ''))
            ->sortDesc()
            ->keys()
            ->first();

        $this->cuotaContrato = number_format($cuota, 2, '.', '');
        $this->montoMaximo = number_format(round($cuota * $filas->count(), 2), 2, '.', '');
        $this->totalCronograma = round($filas->sum(), 2);
    }

    /** Suma del valor en ficha de los vehículos elegidos ('' si ninguno lo tiene). */
    private function sumaValorVehiculos(): string
    {
        $ids = array_filter(array_map(
            fn ($slot) => (int) ($slot['vehiculo_id'] ?? 0),
            $this->contratoVehiculos
        ));
        if ($ids === []) {
            return '';
        }

        // Mismo criterio que seleccionContrato(): valen los vehículos de
        // cualquiera de los deudores (titular o copropietario).
        $duenos = array_values(array_filter([$this->clientId, $this->codeudorClientId]));
        $valores = Vehiculo::whereIn('id', $ids)
            ->where(function ($q) use ($duenos) {
                $q->whereIn('client_id', $duenos)
                    ->orWhereHas('copropietarios', fn ($c) => $c->whereKey($duenos));
            })
            ->pluck('valor')
            ->filter(fn ($v) => $v !== null);

        return $valores->isEmpty()
            ? ''
            : number_format($valores->sum(fn ($v) => (float) $v), 2, '.', '');
    }

    /** Deudor precargado de la ficha (todo editable en el wizard). */
    private function deudorDesdeFicha(Client $client): array
    {
        $sexo = mb_strtoupper(trim((string) $client->sexo)) === 'F' ? 'F' : 'M';

        return [
            'nombre' => mb_strtoupper($client->fullName()),
            'dni' => trim((string) $client->documento),
            // SIEMPRE en masculino: el partial la flexiona con el Genero del
            // deudor. Guardarla ya flexionada rompía la concordancia en cuanto
            // alguien corregía el sexo de la ficha.
            'nacionalidad' => mb_strtoupper(trim((string) ($client->nacionalidad ?: 'PERUANO'))),
            'ocupacion' => mb_strtoupper(trim((string) ($client->ocupacion ?? ''))),
            'estado_civil' => $this->estadoCivilNormalizado($client->estado_civil ?? null),
            'domicilio' => $this->domicilioDe($client),
            'correo' => $this->correoFicha($client),
            'sexo' => $sexo,
        ];
    }

    private function deudorVacio(): array
    {
        return [
            'nombre' => '', 'dni' => '', 'nacionalidad' => 'PERUANO', 'ocupacion' => '',
            'estado_civil' => '', 'domicilio' => '', 'correo' => '', 'sexo' => 'M',
        ];
    }

    /** Correo de la ficha; el hardcodeado del legacy se precarga VACÍO. */
    private function correoFicha(Client $client): string
    {
        $correo = trim((string) $client->email);

        return mb_strtolower($correo) === self::CORREO_LEGACY ? '' : $correo;
    }

    /** Ficha → opción del select de estado civil ('' si no calza ninguna). */
    private function estadoCivilNormalizado(?string $valor): string
    {
        $v = mb_strtoupper(trim((string) $valor));
        if ($v === '') {
            return '';
        }
        foreach (array_keys(self::ESTADOS_CIVILES) as $opcion) {
            if (str_starts_with($v, mb_substr($opcion, 0, 4))) {
                return $opcion;
            }
        }

        return '';
    }

    /** Domicilio legal armado de la ficha (mismo formato que el Anexo 1). */
    /** Domicilio legal en el formato de las maestras (ver DomicilioLegal). */
    private function domicilioDe(Client $client): string
    {
        return DomicilioLegal::deCliente($client);
    }

    /** Client + Credit activo + ids de vehículos del cliente, validados. */
    private function seleccionContrato(): ?array
    {
        $client = Client::findOrFail($this->clientId);

        $credit = Credit::activo()
            ->where('client_id', $this->clientId)
            ->find($this->contratoCreditoId);
        if (! $credit) {
            $this->dispatch('errorAlert', ['message' => 'El crédito seleccionado no es un crédito activo del cliente.']);

            return null;
        }

        $ids = array_map(fn ($slot) => (int) $slot['vehiculo_id'], $this->contratoVehiculos);
        if (count(array_unique($ids)) !== count($ids)) {
            $this->dispatch('errorAlert', ['message' => 'Los vehículos del contrato deben ser distintos.']);

            return null;
        }

        // Cada vehículo debe pertenecer a ALGUNO de los deudores del contrato
        // (titular o copropietario) — no solo al cliente del crédito.
        $duenos = array_values(array_filter([$this->clientId, $this->codeudorClientId]));
        $validos = Vehiculo::noVendidos()->whereIn('id', $ids)
            ->where(function ($q) use ($duenos) {
                $q->whereIn('client_id', $duenos)
                    ->orWhereHas('copropietarios', fn ($c) => $c->whereKey($duenos));
            })
            ->count();
        if ($validos !== count($ids)) {
            $this->dispatch('errorAlert', ['message' => 'Uno de los vehículos seleccionados no pertenece a ninguno de los deudores del contrato.']);

            return null;
        }

        return [$client, $credit, $ids];
    }

    /** $datos con el contrato de claves que espera GeneradorContrato. */
    private function datosContrato(): array
    {
        $preset = $this->presetNormalizado();
        $personas = $preset['personas'] ?? 1;

        $datos = [
            'fecha' => Carbon::parse($this->fechaContrato)->format('d/m/Y'),
            'valor_bien' => $this->valorBien !== '' ? round((float) $this->valorBien, 2) : null,
            'monto_maximo' => $this->montoMaximo !== '' ? round((float) $this->montoMaximo, 2) : null,
            'cuota' => $this->cuotaContrato !== '' ? round((float) $this->cuotaContrato, 2) : null,
            'banco' => $this->bancoDesembolso,
            'clausulas_adicionales' => trim($this->clausulasAdicionales) !== '' ? trim($this->clausulasAdicionales) : null,
            'deudores' => [],
            'codeudor_client_id' => null,
            'empresa' => null,
            'tercero' => null,
            'bienes' => [],
        ];

        if ($personas === 'empresa') {
            $datos['empresa'] = [
                'razon_social' => trim((string) $this->empresa['razon_social']),
                'ruc' => trim((string) $this->empresa['ruc']),
                'partida' => trim((string) $this->empresa['partida']) ?: null,
                'oficina_registral' => trim((string) $this->empresa['oficina_registral']) ?: null,
                'correo' => trim((string) $this->empresa['correo']) ?: null,
                'domicilio' => trim((string) $this->empresa['domicilio']) ?: null,
                'gerente' => [
                    'nombre' => trim((string) $this->gerente['nombre']),
                    'tipo_documento' => trim((string) ($this->gerente['tipo_documento'] ?? 'DNI')) ?: 'DNI',
                    'dni' => trim((string) $this->gerente['dni']),
                    'sexo' => ($this->gerente['sexo'] ?? 'M') === 'F' ? 'F' : 'M',
                    'nacionalidad' => Nacionalidades::normalizar($this->gerente['nacionalidad'] ?? null),
                    'ocupacion' => trim((string) $this->gerente['ocupacion']),
                    'estado_civil' => trim((string) $this->gerente['estado_civil']),
                    'domicilio' => trim((string) $this->gerente['domicilio']),
                    // 19/10 (Antony): el desembolso va SIEMPRE a la cuenta personal del gerente o
                    // representante, nunca a una cuenta de la empresa, así que su banco es el "Banco
                    // del desembolso" ya elegido en el formulario (no se pide dos veces). Solo se
                    // tipea el número de cuenta. Hasta hoy el wizard mandaba los dos vacíos y el
                    // a.4.1 nunca pasaba el guard ("necesita el banco de su cuenta personal").
                    'banco' => ($preset['destino'] ?? 'propio') === 'gerente' && filled($this->bancoDesembolso)
                        ? mb_strtoupper(trim((string) (BancosVoucher::BANCOS[$this->bancoDesembolso] ?? $this->bancoDesembolso)))
                        : trim((string) ($this->gerente['banco'] ?? '')),
                    'cuenta' => trim((string) ($this->gerente['cuenta'] ?? '')),
                ],
            ];
        } else {
            foreach (array_slice(array_values($this->deudores), 0, (int) $personas) as $d) {
                $datos['deudores'][] = [
                    'nombre' => trim((string) $d['nombre']),
                    'dni' => trim((string) $d['dni']),
                    'nacionalidad' => trim((string) $d['nacionalidad']),
                    'ocupacion' => trim((string) $d['ocupacion']),
                    'estado_civil' => trim((string) $d['estado_civil']),
                    'domicilio' => trim((string) $d['domicilio']),
                    'correo' => trim((string) $d['correo']),
                    'sexo' => ($d['sexo'] ?? 'M') === 'F' ? 'F' : 'M',
                ];
            }
            $datos['codeudor_client_id'] = (int) $personas === 2 ? $this->codeudorClientId : null;
        }

        if (($preset['destino'] ?? 'propio') === 'tercero') {
            // Sin 'motivo': es el texto fijo de la maestra y lo arma el generador
            // según quién debe (EL DEUDOR / LA DEUDORA / LOS DEUDORES).
            $datos['tercero'] = [
                'nombre' => trim((string) $this->tercero['nombre']),
                'tipo_documento' => ($this->tercero['tipo_documento'] ?? 'DNI') === 'CE' ? 'CE' : 'DNI',
                'dni' => trim((string) $this->tercero['dni']),
                'cuenta' => trim((string) $this->tercero['cuenta']) ?: null,
            ];
        }

        foreach ($this->contratoVehiculos as $slot) {
            $datos['bienes'][(int) $slot['vehiculo_id']] = [
                'es_futuro' => (bool) $slot['es_futuro'],
                'fecha_acta' => trim((string) $slot['fecha_acta']) ?: null,
                'kardex' => trim((string) $slot['kardex']) ?: null,
                'notario' => Notarios::deSlot($slot),
            ];
        }

        return $datos;
    }

    /**
     * Validación SUAVE del wizard: solo lo imposible es required (modelo,
     * crédito, vehículos, nombre/DNI del deudor, banco de la constancia);
     * el resto son editables que viajan al snapshot tal como queden.
     */
    private function reglasContrato(): array
    {
        $preset = $this->presetNormalizado();

        $reglas = [
            'modeloContrato' => ['required', 'string'],
            'contratoCreditoId' => ['required', 'integer'],
            'fechaContrato' => ['required', 'date'],
            'bancoDesembolso' => ['required', Rule::in(array_keys(BancosVoucher::NOMBRES_LEGALES))],
            'valorBien' => ['nullable', 'numeric', 'min:0'],
            'montoMaximo' => ['nullable', 'numeric', 'min:0'],
            'cuotaContrato' => ['nullable', 'numeric', 'min:0'],
            'clausulasAdicionales' => ['nullable', 'string', 'max:5000'],
            'contratoVehiculos' => ['required', 'array', 'min:1'],
            'contratoVehiculos.*.vehiculo_id' => ['required', 'integer'],
            'contratoVehiculos.*.fecha_acta' => ['nullable', 'date'],
            'contratoVehiculos.*.kardex' => ['nullable', 'string', 'max:20'],
            'contratoVehiculos.*.kardex_num' => ['nullable', 'string', 'max:10'],
            'contratoVehiculos.*.notario' => ['nullable', 'string', 'max:120'],
            'contratoVehiculos.*.notario_otro' => ['nullable', 'string', 'max:120'],
        ];

        if (! $preset) {
            return $reglas; // sin modelo válido, 'modeloContrato' dispara el error
        }

        if ($preset['personas'] === 'empresa') {
            $reglas += [
                'empresa.razon_social' => ['required', 'string', 'max:200'],
                'empresa.ruc' => ['required', 'string', 'max:15'],
                'empresa.partida' => ['nullable', 'string', 'max:30'],
                'empresa.oficina_registral' => ['nullable', 'string', 'max:80'],
                'empresa.correo' => ['nullable', 'email', 'max:150'],
                'empresa.domicilio' => ['nullable', 'string', 'max:300'],
                'gerente.nombre' => ['required', 'string', 'max:150'],
                'gerente.dni' => ['required', 'string', 'max:15'],
                'gerente.sexo' => ['required', Rule::in(['M', 'F'])],
                'gerente.tipo_documento' => ['required', Rule::in(['DNI', 'CE'])],
                'gerente.nacionalidad' => ['required', 'string', 'max:50'],
                'gerente.ocupacion' => ['nullable', 'string', 'max:100'],
                'gerente.estado_civil' => ['nullable', 'string', 'max:30'],
                'gerente.domicilio' => ['nullable', 'string', 'max:300'],
            ];
        } else {
            for ($i = 0; $i < (int) $preset['personas']; $i++) {
                $reglas["deudores.{$i}.nombre"] = ['required', 'string', 'max:200'];
                $reglas["deudores.{$i}.dni"] = ['required', 'string', 'max:15'];
                $reglas["deudores.{$i}.sexo"] = ['required', Rule::in(['M', 'F'])];
                $reglas["deudores.{$i}.nacionalidad"] = ['nullable', 'string', 'max:50'];
                $reglas["deudores.{$i}.ocupacion"] = ['nullable', 'string', 'max:100'];
                $reglas["deudores.{$i}.estado_civil"] = ['nullable', 'string', 'max:30'];
                $reglas["deudores.{$i}.domicilio"] = ['nullable', 'string', 'max:300'];
                $reglas["deudores.{$i}.correo"] = ['nullable', 'email', 'max:150'];
            }
        }

        if ($preset['destino'] === 'tercero') {
            $reglas += [
                'tercero.nombre' => ['required', 'string', 'max:150'],
                'tercero.tipo_documento' => ['required', Rule::in(['DNI', 'CE'])],
                'tercero.dni' => ['required', 'string', 'max:15'],
                // 18/09: sin 'tercero.banco'. El banco del depósito es
                // bancoDesembolso (el único que cita la constancia); este se
                // exigía y nunca llegaba al contrato: pedía el banco dos veces.
                'tercero.cuenta' => ['nullable', 'string', 'max:40'],
            ];
        }

        return $reglas;
    }

    private function mensajesContrato(): array
    {
        return [
            'modeloContrato.required' => $this->decisionesPorElegir() !== ''
                ? 'Elige '.$this->decisionesPorElegir().'.'
                : 'Selecciona el modelo del contrato.',
            'contratoCreditoId.required' => 'Selecciona el crédito que garantiza el contrato.',
            'fechaContrato.required' => 'Indica la fecha del contrato.',
            'fechaContrato.date' => 'La fecha del contrato no es válida.',
            'bancoDesembolso.required' => 'Elige el banco del desembolso (la cláusula de constancia lo menciona).',
            'bancoDesembolso.in' => 'Banco del desembolso no válido.',
            'valorBien.numeric' => 'El valor del bien debe ser un número.',
            'valorBien.min' => 'El valor del bien no puede ser negativo.',
            'montoMaximo.numeric' => 'El monto máximo debe ser un número.',
            'montoMaximo.min' => 'El monto máximo no puede ser negativo.',
            'cuotaContrato.numeric' => 'La cuota debe ser un número.',
            'cuotaContrato.min' => 'La cuota no puede ser negativa.',
            'clausulasAdicionales.max' => 'Las cláusulas adicionales no deben exceder 5000 caracteres.',
            'contratoVehiculos.required' => 'El modelo requiere al menos un vehículo en garantía.',
            'contratoVehiculos.min' => 'El modelo requiere al menos un vehículo en garantía.',
            'contratoVehiculos.*.vehiculo_id.required' => 'Selecciona el vehículo de este slot de garantía.',
            'contratoVehiculos.*.vehiculo_id.integer' => 'Vehículo no válido.',
            'deudores.*.nombre.required' => 'Ingresa el nombre completo del deudor.',
            'deudores.*.dni.required' => 'Ingresa el DNI del deudor.',
            'deudores.*.sexo.required' => 'Indica el sexo del deudor (define EL DEUDOR / LA DEUDORA).',
            'deudores.*.sexo.in' => 'El sexo del deudor debe ser M o F.',
            'deudores.*.correo.email' => 'El correo del deudor no es válido.',
            'empresa.razon_social.required' => 'Ingresa la razón social de la empresa deudora.',
            'empresa.ruc.required' => 'Ingresa el RUC de la empresa deudora.',
            'empresa.correo.email' => 'El correo de la empresa no es válido.',
            'gerente.nombre.required' => 'Ingresa el nombre del gerente general.',
            'gerente.dni.required' => 'Ingresa el DNI del gerente general.',
            'gerente.sexo.required' => 'Indica el género del gerente general.',
            'gerente.nacionalidad.required' => 'Indica la nacionalidad del gerente general.',
            'gerente.sexo.in' => 'El género del gerente debe ser M o F.',
            'tercero.nombre.required' => 'Ingresa el nombre del tercero autorizado a recibir el desembolso.',
            'tercero.dni.required' => 'Ingresa el documento del tercero autorizado.',
        ];
    }

    /**
     * Mensaje legible de una excepción del generador: si el servicio lanzó
     * una excepción de validación con lista pública "errores", se muestran
     * tal cual; en cualquier otro caso se reporta y se muestra el mensaje.
     */
    private function mensajeDeExcepcion(\Throwable $e, string $prefijo): string
    {
        $errores = $e->errores ?? null;
        if (is_array($errores) && $errores !== []) {
            return $prefijo.': '.implode(' · ', array_map('strval', $errores));
        }

        report($e);

        return $prefijo.': '.$e->getMessage();
    }

    /**
     * Catálogo agrupado para el select del modelo: 'Con GPS' / 'Custodia' /
     * 'Sin GPS' (vacío si el catálogo aún no está disponible).
     */
    /**
     * Modelos que el selector puede ofrecer para ESTE cliente, agrupados por
     * tipo de garantía.
     *
     * Filtrado por la ficha: un cliente con sexo M no ve los modelos
     * "Deudora", una persona jurídica solo ve la serie a.4, y los de dos
     * deudores aparecen únicamente si el contrato lleva codeudor. Antes se
     * ofrecían todos y elegir "a.2 Deudora" sobre un hombre producía un
     * contrato en masculino sin ninguna advertencia.
     */
    private function modelosAgrupados(): array
    {
        try {
            $client = Client::find($this->clientId);
            $aplicables = ModelosContrato::aplicables(
                sexo: $client?->sexo,
                juridica: (bool) $client?->esPersonaJuridica(),
                conCodeudor: $this->codeudorClientId !== null,
            );
        } catch (\Throwable) {
            return [];
        }

        $grupos = ['Con GPS' => [], 'Custodia' => [], 'Sin GPS' => []];
        foreach ($aplicables as $clave => $preset) {
            $grupos[$preset['custodia'] ? 'Custodia' : ($preset['gps'] ? 'Con GPS' : 'Sin GPS')][$clave] = $preset['nombre'];
        }

        return array_filter($grupos);
    }

    /** Documentos que salen del contrato emitido: no se pueden emitir antes que él. */
    private const DESPUES_DEL_CONTRATO = ['djprop', 'djpubli'];

    /**
     * Préstamo elegido en la ruta del expediente de la ficha (20/11/2026): la lista de documentos es la de
     * ese préstamo. null fuera de la ficha, o si en la ficha se sigue el préstamo de la ruta.
     */
    #[Reactive]
    public ?int $prestamo = null;

    /**
     * Préstamo cuya lista de documentos se muestra (20/11/2026). Por defecto, el de la ruta del
     * expediente; fuera de la ficha, con varios préstamos activos, se cambia desde la misma lista.
     */
    public ?int $listaCreditoId = null;

    /** Un préstamo nuevo desde la pestaña Préstamos: la lista vuelve al de la ruta, que ahora es ese. */
    #[On('prestamo-creado')]
    public function alCrearPrestamo(): void
    {
        $this->listaCreditoId = null;
    }

    /**
     * Botón "Emitir" de la lista de documentos (20/11/2026): abre el modal de siempre y deja elegido el
     * préstamo de la lista, para que no haya que buscarlo entre los créditos del cliente (uno de cada
     * cinco clientes con préstamo tiene dos o más activos). Elegirlo aquí hace lo mismo que elegirlo a
     * mano en el modal: se llama al mismo `updated…` que dispara el selector.
     */
    public function emitirDeLaLista(string $tipo): void
    {
        match ($tipo) {
            'contrato' => $this->abrirModalContrato(),
            'anexo1' => $this->abrirModalAnexo1(),
            'anexo2' => $this->abrirModalAnexo2(),
            'djprop', 'djpubli' => $this->abrirModalDeclaracion($tipo),
            default => abort(404),
        };

        $credito = $this->prestamosDeLaLista(Client::findOrFail($this->clientId))['credito'];
        if ($credito === null) {
            return;
        }
        if ($tipo === 'contrato' && $this->contratoCreditoId !== $credito) {
            $this->contratoCreditoId = $credito;
            $this->updatedContratoCreditoId();
        } elseif ($tipo === 'anexo1' && $this->creditoId !== $credito) {
            $this->creditoId = $credito;
            $this->updatedCreditoId();
        } elseif ($tipo === 'anexo2' && $this->anexo2CreditoId !== $credito) {
            $this->anexo2CreditoId = $credito;
            $this->updatedAnexo2CreditoId();
        } elseif (in_array($tipo, self::DESPUES_DEL_CONTRATO, true) && $this->djCreditoId !== $credito
            && $this->creditosConContrato()->contains('id', $credito)) {
            $this->djCreditoId = $credito;
            $this->updatedDjCreditoId();
        }
    }

    /**
     * Préstamos activos del cliente a los que se les piden documentos (o que ya tienen alguno), con lo que
     * cada uno tiene emitido, y cuál se muestra en la lista: el elegido, si no el de la ruta del expediente.
     * Un préstamo que viene de una refinanciación no entra: sus documentos son los del original.
     *
     * @return array{opciones: Collection<int, array{id: int, fecha: ?string, emitidos: list<string>}>, credito: ?int, sin_prestamo: bool}
     */
    private function prestamosDeLaLista(Client $client): array
    {
        $activos = $this->creditosActivos();
        $emitidos = DocumentoCliente::where('client_id', $this->clientId)->where('estado', 'emitido')
            ->whereIn('credit_id', $activos->pluck('id'))->get(['credit_id', 'tipo'])
            ->groupBy('credit_id')
            ->map(fn (Collection $docs) => $docs->pluck('tipo')->unique()->values()->all());

        $opciones = $activos
            ->filter(fn (Credit $c) => RutaExpediente::pideDocumentos($client->zona, (bool) $c->refinanciado) || $emitidos->has($c->id))
            ->map(fn (Credit $c) => ['id' => (int) $c->id, 'fecha' => $c->fecha_prestamo?->format('d/m/Y'), 'emitidos' => $emitidos->get($c->id, [])])
            ->values();
        $ids = $opciones->pluck('id');
        // En la ficha manda el préstamo de la barra: si a ese no se le piden documentos, no hay lista.
        if ($this->prestamo !== null && $activos->contains('id', $this->prestamo) && ! $ids->contains($this->prestamo)) {
            return ['opciones' => collect(), 'credito' => null, 'sin_prestamo' => false];
        }
        $elegido = $this->prestamo ?? $this->listaCreditoId;
        $deLaRuta = RutaExpediente::creditoEnCurso($this->clientId);

        return [
            'opciones' => $opciones,
            'credito' => match (true) {
                $elegido !== null && $ids->contains($elegido) => $elegido,
                $deLaRuta !== null && $ids->contains($deLaRuta) => $deLaRuta,
                default => $ids->first(),
            },
            'sin_prestamo' => $activos->isEmpty(),
        ];
    }

    /**
     * Lista ordenada de documentos de un préstamo (20/11/2026, ruta del expediente; Antony: "que el flujo
     * hasta generar sus documentos les sea amigable"): Contrato → Anexo 1 → Anexo 2 → DJ de propiedad → DJ
     * de publicidad y, al final, el SIGM; cada uno emitido o por emitir, y cuál sigue. Solo ordena y
     * muestra: los botones abren los mismos modales de siempre, con sus mismas reglas (emitirDeLaLista).
     *
     * Las declaraciones juradas y el SIGM salen del contrato emitido: hasta que exista no se ofrecen.
     *
     * Se muestra cuando al préstamo se le piden documentos (garantía mobiliaria, no refinanciación) o ya
     * tiene alguno, igual que la barra de la ruta; a los demás no se les pide nada.
     *
     * @return array{mostrar: bool, credito: ?int, opciones: list<array{id: int, fecha: ?string, emitidos: int}>, emitidos: int, total: int, tiene_contrato: bool, filas: list<array{tipo: string, num: int, nombre: string, corto: string, emitido: bool, sigue: bool, espera_contrato: bool, puede_emitir: bool}>}
     */
    private function listaDocumentos(Client $client): array
    {
        $prestamos = $this->prestamosDeLaLista($client);
        $credito = $prestamos['credito'];
        // El selector de la lista muestra siempre el préstamo que se está viendo.
        $this->listaCreditoId = $credito;
        $requeridos = array_keys(RutaExpediente::documentos());
        $emitidos = $credito === null ? [] : ($prestamos['opciones']->firstWhere('id', $credito)['emitidos'] ?? []);
        $tieneContrato = in_array('contrato', $emitidos, true);

        $filas = [];
        $sigue = null;
        foreach ($requeridos as $i => $tipo) {
            $emitido = in_array($tipo, $emitidos, true);
            // "Sigue este": el primero sin emitir, solo si ya hay préstamo sobre el que emitirlo.
            $esElQueSigue = ! $emitido && $sigue === null && $credito !== null;
            if ($esElQueSigue) {
                $sigue = $tipo;
            }
            $esperaContrato = ! $emitido && ! $tieneContrato && in_array($tipo, self::DESPUES_DEL_CONTRATO, true);
            $nombre = DocumentoCliente::TIPOS[$tipo] ?? $tipo;
            $filas[] = [
                // 'corto' es lo que cabe en la tarjeta: "Anexo 2" por "Anexo 2 — Constancia de entrega".
                'tipo' => $tipo, 'num' => $i + 1, 'nombre' => $nombre, 'corto' => Str::before($nombre, ' — '),
                'emitido' => $emitido, 'sigue' => $esElQueSigue, 'espera_contrato' => $esperaContrato,
                'puede_emitir' => ! $emitido && ! $esperaContrato && $credito !== null,
            ];
        }

        return [
            'mostrar' => $prestamos['opciones']->isNotEmpty()
                || ($prestamos['sin_prestamo'] && RutaExpediente::conGarantiaMobiliaria($client->zona)),
            'credito' => $credito,
            'opciones' => $prestamos['opciones']
                ->map(fn (array $o) => ['id' => $o['id'], 'fecha' => $o['fecha'], 'emitidos' => count(array_intersect($requeridos, $o['emitidos']))])
                ->all(),
            'emitidos' => count(array_filter($filas, fn (array $f) => $f['emitido'])),
            'total' => count($filas),
            'tiene_contrato' => $tieneContrato,
            'filas' => $filas,
        ];
    }

    public function render()
    {
        $client = Client::findOrFail($this->clientId);

        $todosLosDocumentos = DocumentoCliente::with(['credit', 'generadoPor'])
            ->where('client_id', $this->clientId)
            ->orderByDesc('id')
            ->get();
        $anulados = $todosLosDocumentos->where('estado', 'anulado')->count();
        $documentos = $this->verAnulados
            ? $todosLosDocumentos
            : $todosLosDocumentos->where('estado', '<>', 'anulado')->values();

        // Buscador de codeudor del contrato (mín. 2 caracteres, máx. 10 resultados)
        $presetContrato = $this->presetNormalizado();
        $codeudoresEncontrados = collect();
        $term = trim($this->buscarCodeudor);
        if ($presetContrato && $presetContrato['personas'] === 2 && ! $this->codeudorClientId && mb_strlen($term) >= 2) {
            $codeudoresEncontrados = Client::active()
                ->where('id', '!=', $this->clientId)
                ->where(function ($q) use ($term) {
                    $q->where('documento', 'like', "%{$term}%")
                        ->orWhereRaw("CONCAT_WS(' ', apellido_pat, apellido_mat, nombre) LIKE ?", ["%{$term}%"])
                        ->orWhereRaw("CONCAT_WS(' ', nombre, apellido_pat, apellido_mat) LIKE ?", ["%{$term}%"]);
                })
                ->orderBy('apellido_pat')
                ->limit(10)
                ->get();
        }

        // Anexo 2: campos del combo identificado por la lectura
        $camposAnexo2 = BancosVoucher::esComboValido($this->anexo2Banco, $this->anexo2Modalidad)
            ? BancosVoucher::campos($this->anexo2Banco, $this->anexo2Modalidad)
            : [];
        $formato2Ok = $this->anexo2DosVouchers && BancosVoucher::esComboValido($this->anexo2Banco2, $this->anexo2Modalidad2);

        $creditosDelContrato = $this->creditosDelContrato();

        return view('livewire.clients.documentos', [
            'client' => $client,
            'documentos' => $documentos,
            // 20/11 (ruta del expediente): los documentos del préstamo en curso, en orden y con su estado.
            'listaDocumentos' => $this->listaDocumentos($client),
            'documentosAnulados' => $anulados,
            'creditosActivos' => $this->creditosActivos(),
            'creditosConEstado' => $this->creditosConEstado(),
            // Trello #145: la lista de créditos del contrato, en negrita los del día y en rojo los anteriores.
            'creditosDelContrato' => $creditosDelContrato,
            'claseCreditoContrato' => collect($creditosDelContrato)
                ->first(fn (array $item): bool => (int) $item['credit']->id === (int) $this->contratoCreditoId)['clase'] ?? '',
            // 30/10: declaraciones juradas (créditos con contrato y placas de ese contrato).
            'creditosConContrato' => $this->creditosConContrato(),
            'placasDeclaracion' => $this->placasDeclaracion(),
            'djEligePlaca' => $this->djEligePlaca(),
            // 30/10: módulo SIGM (Agregado 03) del crédito elegido y lo inscrito de cada crédito con contrato.
            'sigm' => $this->datosSigm(),
            'inscripcionesSigm' => $this->creditosConContrato()
                ->mapWithKeys(fn (Credit $c) => [$c->id => GeneradorSigm::constitucionDe($c)]),
            'vehiculos' => $this->vehiculosCliente(),
            // 18/09: los codeudores que saldrían en el Anexo 1 (copropietarios
            // de los vehículos MARCADOS), para mostrarlos en el modal.
            'codeudoresAnexo1' => $this->codeudoresDelAnexo1(),
            'modelosAgrupados' => $this->modelosAgrupados(),
            'presetContrato' => $presetContrato,
            // Trello #146: garantía y destino nacen en blanco; aquí va lo que falta elegir ('' = nada).
            'porElegirContrato' => $this->decisionesPorElegir(),
            'esEmpresaContrato' => $client->esPersonaJuridica(),
            // El depósito a tercero, solo donde el catálogo tiene modelo para lo elegido.
            'puedeTerceroContrato' => $this->puedeTercero($client),
            'codeudoresEncontrados' => $codeudoresEncontrados,
            'bancosDesembolso' => BancosVoucher::NOMBRES_LEGALES,
            'estadosCiviles' => self::ESTADOS_CIVILES,
            'camposAnexo2' => $camposAnexo2,
            'tituloVoucherAnexo2' => $camposAnexo2 !== []
                ? BancosVoucher::titulo($this->anexo2Banco, $this->anexo2Modalidad)
                : '',
            'tituloVoucherAnexo2b' => $formato2Ok ? BancosVoucher::titulo($this->anexo2Banco2, $this->anexo2Modalidad2) : '',
            'montoDesembolsoAnexo2' => $this->importeCreditoAnexo2(),
            // 18/09: cotejos automáticos del voucher leído (monto vs desembolso,
            // beneficiario vs cliente), a la vista ANTES de generar.
            'chequeosAnexo2' => $this->chequeosAnexo2($client),
        ]);
    }
}
