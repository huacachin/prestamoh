<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Models\Credit;
use App\Models\CreditVehiculo;
use App\Models\Vehiculo;
use App\Services\Factiliza;
use App\Support\Audit;
use App\Support\ConReglasDeEliminacion;
use App\Support\CorreoEnPartes;
use App\Support\Documentos\Nacionalidades;
use App\Support\PlacaRegistrada;
use App\Support\RutaExpediente;
use App\Support\Ubigeo;
use App\Support\VehiculoCatalogos;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;

/**
 * Vehículos del cliente (pestaña de /clients/{id}/edit, 28/08).
 *
 * Hasta ahora los vehículos SOLO se podían crear en el alta y no había
 * ninguna pantalla para agregar uno nuevo, corregir una placa mal tecleada
 * ni borrar: un cliente con dos vehículos solo se armaba por SQL.
 */
class Vehiculos extends Component
{
    use ConReglasDeEliminacion;

    #[Locked]
    public int $clientId;

    public Client $client;

    public bool $puedeEditar = true;

    /** Fila en edición: null = ninguna, 0 = alta nueva, N = id del vehículo. */
    public ?int $editandoId = null;

    public bool $creando = false;

    // Campos del formulario de la fila
    public string $placa = '';

    public string $marca = '';

    public string $modelo = '';

    public string $nro_motor = '';

    public string $nro_serie = '';

    public string $categoria = '';

    public string $anio_modelo = '';

    public string $carroceria = '';

    public string $color = '';

    public string $combustible = '';

    public $valor = null;

    public ?string $msg = null;

    public ?string $msgType = null;

    /**
     * Campos que llenó la consulta de placa (se pintan en rojo).
     *
     * @var array<int, string>
     */
    public array $autoCampos = [];

    /**
     * Vehículo que ya tiene la placa escrita (30/10): el aviso nombra al cliente
     * y enlaza su ficha. Lo llenan consultarPlaca() y la validación de guardar().
     *
     * @var array{placa: string, vehiculo_id: int, client_id: int, cliente: string, url: string}|null
     */
    public ?array $placaRegistrada = null;

    // ── Copropietario (tramo D) ──
    // El vehículo compartido habilita los contratos de dos deudores (a.3.x):
    // el wizard precarga al copropietario como codeudor y filtra los modelos.

    /** Vehículo cuyo panel de copropietario está abierto (null = ninguno). */
    public ?int $coproVehiculoId = null;

    /** 25/09: el buscador y el alta rápida solo se muestran al pulsar "Agregar copropietario". */
    public bool $coproAgregando = false;

    public string $buscarCopro = '';

    /** Alta rápida de PERSONA RELACIONADA (es_relacionado=1): solo los datos
     *  que el contrato exige — sin expediente, asesor ni capital. */
    public bool $coproCreando = false;

    public array $nuevoCopro = [
        'tipo_documento' => 'DNI', 'documento' => '', 'nombre' => '',
        // 25/11 (Antony): sexo, nacionalidad y estado civil nacen en blanco y la consulta del
        // documento no los toca; los elige quien registra (obligatorios), como en Nuevo cliente.
        'apellido_pat' => '', 'apellido_mat' => '', 'sexo' => '',
        'nacionalidad' => '', 'ocupacion' => 'transportista',
        'estado_civil' => '', 'direccion' => '', 'distrito' => '',
        'provincia' => 'Lima', 'departamento' => 'Lima', 'email' => '',
        // 05/11 (Trello, tarjeta 4): el correo en dos partes, como en Nuevo cliente.
        'email_usuario' => '', 'email_dominio' => '', 'email_dominio_otro' => '',
        'celular1' => '', // 24/09: faltaba y el anexo 1 imprime el celular de cada deudor
    ];

    public ?string $coproDocMsg = null;

    /** 'err' cuando el aviso del alta rápida es un rechazo (p. ej. el DNI es del titular). */
    public ?string $coproDocMsgType = null;

    /**
     * Campos del alta rápida que llenó la consulta de documento — se pintan
     * EN ROJO (convención de toda la casa: lo que viene de la API se
     * distingue de lo tecleado).
     *
     * @var array<int, string>
     */
    public array $autoCopro = [];

    /** 20/11: préstamo cuyo paso a paso muestra la ruta de la ficha (null = el de la ruta). */
    #[Reactive]
    public ?int $prestamo = null;

    // ── Vehículo vendido (04/12/2026, Antony, cliente 1270) ──

    /** Vehículo cuyo formulario "Vendido" está abierto (null = ninguno). */
    public ?int $vendiendoId = null;

    /** Día de la venta (por defecto, hoy). */
    public string $fechaVenta = '';

    public function mount(int $id, ?int $prestamo = null): void
    {
        $this->client = Client::findOrFail($id);
        $this->clientId = $id;
        $this->prestamo = $prestamo;

        // Analista (scope-propio): solo su cartera y sin editar
        abort_if(
            (auth()->user()?->can('clientes.scope-propio') ?? false)
            && (int) $this->client->asesor_id !== (int) auth()->id(),
            403, 'Este cliente no pertenece a tu cartera.'
        );
        $this->puedeEditar = ! (auth()->user()?->can('clientes.scope-propio') ?? false);
    }

    protected function rules(): array
    {
        $ignorar = $this->editandoId ?: null;

        return [
            // 16/10 (Antony): el vehículo no se guarda si no están TODOS los campos completos.
            // 30/10: la placa repetida dice en qué cliente está (PlacaRegistrada, sin guiones ni espacios).
            'placa' => ['required', 'string', 'max:10', function (string $attribute, mixed $value, \Closure $fail) use ($ignorar): void {
                if ($registrada = PlacaRegistrada::buscar((string) $value, $ignorar)) {
                    $this->placaRegistrada = $registrada;
                    $fail(PlacaRegistrada::mensaje($registrada, $this->clientId));
                }
            }],
            'marca' => 'required|string|max:50',
            'modelo' => 'required|string|max:50',
            'nro_motor' => 'required|string|max:30',
            'nro_serie' => 'required|string|max:30',
            'categoria' => 'required|string|max:30',
            'anio_modelo' => 'required|string|max:10',
            'carroceria' => 'required|string|max:50',
            'color' => 'required|string|max:50',
            'combustible' => 'required|string|max:30',
            'valor' => 'required|numeric|gt:0',
        ];
    }

    protected function messages(): array
    {
        return [
            'marca.required' => 'Ingresa la marca.',
            'modelo.required' => 'Ingresa el modelo.',
            'nro_motor.required' => 'Ingresa el N° de motor.',
            'nro_serie.required' => 'Ingresa el N° de serie.',
            'categoria.required' => 'Selecciona la categoría.',
            'anio_modelo.required' => 'Ingresa el año de modelo.',
            'carroceria.required' => 'Selecciona la carrocería.',
            'color.required' => 'Selecciona el color.',
            'combustible.required' => 'Selecciona el combustible.',
            'valor.required' => 'Ingresa el valor del vehículo.',
            'valor.gt' => 'El valor del vehículo debe ser mayor que cero.',
            'placa.required' => 'La placa es obligatoria.',
        ];
    }

    public function nuevo(): void
    {
        $this->autorizarEdicion();
        $this->limpiarFormulario();
        $this->creando = true;
        $this->editandoId = null;
    }

    public function editar(int $id): void
    {
        $this->autorizarEdicion();
        $v = Vehiculo::where('client_id', $this->clientId)->noVendidos()->findOrFail($id);

        $this->editandoId = $id;
        $this->creando = false;
        $this->autoCampos = [];
        $this->placaRegistrada = null;
        foreach (['placa', 'marca', 'modelo', 'nro_motor', 'nro_serie', 'categoria', 'anio_modelo', 'carroceria', 'color', 'combustible'] as $campo) {
            $this->{$campo} = (string) ($v->{$campo} ?? '');
        }
        $this->valor = $v->valor;
        $this->resetErrorBag();
        $this->msg = null;
    }

    public function cancelar(): void
    {
        $this->limpiarFormulario();
    }

    public function guardar(): void
    {
        $this->autorizarEdicion();

        foreach (['placa', 'nro_motor', 'nro_serie'] as $campo) {
            $this->{$campo} = strtoupper(trim($this->{$campo}));
        }
        $this->placaRegistrada = null;
        $this->validate();

        $datos = [
            'client_id' => $this->clientId,
            'placa' => $this->placa,
            'marca' => $this->marca ?: null,
            'modelo' => $this->modelo ?: null,
            'nro_motor' => $this->nro_motor ?: null,
            'nro_serie' => $this->nro_serie ?: null,
            'categoria' => $this->categoria ?: null,
            'anio_modelo' => $this->anio_modelo ?: null,
            'carroceria' => $this->carroceria ?: null,
            'color' => $this->color ?: null,
            'combustible' => $this->combustible ?: null,
            'valor' => ($this->valor === '' || $this->valor === null) ? null : $this->valor,
        ];

        if ($this->editandoId) {
            $v = Vehiculo::where('client_id', $this->clientId)->noVendidos()->findOrFail($this->editandoId);
            $v->update($datos);
            $this->msg = "Vehículo {$this->placa} actualizado.";
        } else {
            Vehiculo::create($datos);
            $this->msg = "Vehículo {$this->placa} agregado.";
        }
        // 13/10: lo escrito en categoría, carrocería, color o combustible queda en el catálogo para la próxima.
        VehiculoCatalogos::recordarDe($datos);

        $this->msgType = 'ok';
        $this->limpiarFormulario();
        $this->dispatch('expediente-actualizado'); // 20/11: la barra de la ruta de la ficha se recalcula
    }

    public function eliminar(int $id): void
    {
        $this->autorizarEdicion();
        $v = Vehiculo::where('client_id', $this->clientId)->findOrFail($id);
        if ($this->eliminacionBloqueada($v)) {
            return;
        }
        $placa = $v->placa;
        $v->delete();

        $this->msgType = 'ok';
        $this->msg = "Vehículo {$placa} eliminado.";
        $this->limpiarFormulario();
        $this->dispatch('expediente-actualizado');
    }

    /** Autocompleta el formulario con los datos de la placa (Factiliza). */
    public function consultarPlaca(Factiliza $api): void
    {
        $this->autorizarEdicion();

        $placa = strtoupper(trim($this->placa));
        if ($placa === '') {
            $this->msgType = 'err';
            $this->msg = 'Escribe la placa que quieres consultar.';

            return;
        }

        // 30/10 (Antony): la placa ya registrada se avisa al buscarla, sin consultar la API.
        $this->resetErrorBag('placa');
        $this->placaRegistrada = PlacaRegistrada::buscar($placa, $this->editandoId ?: null);
        if ($this->placaRegistrada !== null) {
            $this->msg = null;
            $this->addError('placa', PlacaRegistrada::mensaje($this->placaRegistrada, $this->clientId));

            return;
        }

        $resultado = $api->placa($placa);
        if (! $resultado['ok']) {
            $this->msgType = 'err';
            $this->msg = $resultado['error'].' Puedes completar los datos a mano.';

            return;
        }

        $this->autoCampos = [];
        foreach ($resultado['data'] as $campo => $valor) {
            if ($valor !== '' && property_exists($this, $campo)) {
                $this->{$campo} = $valor;
                $this->autoCampos[] = $campo;
            }
        }

        $this->msgType = 'ok';
        $this->msg = "Datos de la placa {$placa} cargados. Verifica antes de guardar.";
    }

    // ── Copropietario ──

    public function abrirCopro(int $vehiculoId): void
    {
        $this->autorizarEdicion();
        Vehiculo::where('client_id', $this->clientId)->noVendidos()->findOrFail($vehiculoId);
        $this->coproVehiculoId = $this->coproVehiculoId === $vehiculoId ? null : $vehiculoId;
        $this->cancelarAgregarCopro();
    }

    public function agregarCopro(): void
    {
        $this->autorizarEdicion();
        $this->coproAgregando = true;
        $this->buscarCopro = '';
    }

    public function cancelarAgregarCopro(): void
    {
        $this->coproAgregando = false;
        $this->buscarCopro = '';
        $this->cancelarCrearCopro();
    }

    public function vincularCopro(int $vehiculoId, int $clientId): void
    {
        $this->autorizarEdicion();
        $v = Vehiculo::where('client_id', $this->clientId)->findOrFail($vehiculoId);

        if ($clientId === $this->clientId) {
            $this->msgType = 'err';
            $this->msg = $this->avisoTitular();
            $this->dispatch('errorAlert', ['message' => $this->msg]);

            return;
        }

        $copro = Client::active()->find($clientId);
        if (! $copro) {
            $this->msgType = 'err';
            $this->msg = 'El cliente seleccionado no está activo.';

            return;
        }

        if ($v->copropietarios()->whereKey($clientId)->exists()) {
            $this->msgType = 'warn';
            $this->msg = "{$copro->fullName()} ya era copropietario del vehículo {$v->placa}.";
            $this->cancelarAgregarCopro();

            return;
        }

        $v->copropietarios()->syncWithoutDetaching([$clientId => ['rol' => 'copropietario']]);

        Audit::log("Vinculó a {$copro->fullName()} como copropietario del vehículo {$v->placa}", $this->client);
        $this->msgType = 'ok';
        $this->msg = "{$copro->fullName()} quedó como copropietario del vehículo {$v->placa}.";
        // El panel queda abierto mostrando la tabla con el recién vinculado.
        $this->cancelarAgregarCopro();
    }

    public function abrirCrearCopro(): void
    {
        $this->autorizarEdicion();
        $this->coproAgregando = true;
        $this->coproCreando = true;
        $this->coproDocMsg = null;
        // Si lo tipeado en el buscador parece un documento, arranca cargado.
        $term = trim($this->buscarCopro);
        if (preg_match('/^\d{8,12}$/', $term)) {
            $this->nuevoCopro['documento'] = $term;
        }
        $this->resetErrorBag();
    }

    /** Cascada Departamento → Provincia → Distrito del alta rápida (Trello, tarjeta 4). */
    public function updatedNuevoCopro(mixed $valor, ?string $clave = null): void
    {
        // Sin clave se cambió el arreglo entero: solo se normaliza.
        if ($clave === null || in_array($clave, ['departamento', 'provincia'], true)) {
            $this->nuevoCopro = Ubigeo::encadenar($this->nuevoCopro, $clave);
        }
    }

    public function cancelarCrearCopro(): void
    {
        $this->coproCreando = false;
        $this->reset('nuevoCopro', 'coproDocMsg', 'coproDocMsgType', 'autoCopro');
        $this->resetErrorBag();
    }

    /**
     * 10/10 (Antony, caso DNI 71555128 en la ficha 1372): el DNI del propio titular
     * se rechazaba en silencio por las tres vías (buscador sin resultados,
     * consulta que cerraba el formulario, "documento ya registrado") y confundía.
     * Un solo texto para las tres, con el nombre, pegado a donde se está trabajando.
     */
    public function avisoTitular(): string
    {
        $quien = $this->client->sexo === 'F' ? 'de la titular' : 'del titular';

        return "Ese documento es {$quien}, {$this->client->fullName()}: el copropietario tiene que ser otra persona.";
    }

    /** true si lo tecleado en el buscador apunta al titular (documento o nombre). */
    private function buscaAlTitular(string $term): bool
    {
        if ($term === '' || mb_strlen($term) < 2) {
            return false;
        }
        $c = $this->client;
        $nombres = [$c->fullName(), trim("{$c->nombre} {$c->apellido_pat} {$c->apellido_mat}")];

        return str_contains((string) $c->documento, $term)
            || collect($nombres)->contains(fn ($n) => mb_stripos($n, $term) !== false);
    }

    /** Autocompleta la persona desde RENIEC/Migraciones (mismo servicio del alta). */
    public function consultarDocCopro(Factiliza $api): void
    {
        $this->autorizarEdicion();
        $doc = trim($this->nuevoCopro['documento']);
        if ($doc === '') {
            $this->coproDocMsg = 'Escribe el documento que quieres consultar.';

            return;
        }

        // Si ya existe una ficha con ese documento (cliente o relacionado),
        // no se duplica: se vincula esa directamente. Si es la del propio
        // titular, el aviso se queda pegado al campo (el formulario no se cierra).
        $existente = Client::where('documento', $doc)->first();
        if ($existente !== null && $existente->id === $this->clientId) {
            $this->coproDocMsgType = 'err';
            $this->coproDocMsg = $this->avisoTitular();
            $this->dispatch('errorAlert', ['message' => $this->coproDocMsg]);

            return;
        }
        if ($existente !== null) {
            $this->vincularCopro((int) $this->coproVehiculoId, $existente->id);
            $this->cancelarCrearCopro();

            return;
        }

        $r = $this->nuevoCopro['tipo_documento'] === 'CE' ? $api->cee($doc) : $api->dni($doc);
        if (! $r['ok']) {
            $this->coproDocMsg = $r['error'].' Puedes completar los datos a mano.';

            return;
        }

        // Lo que llena la API se pinta EN ROJO ($autoCopro → .campo-api).
        $this->autoCopro = [];
        foreach (['nombre', 'apellido_pat', 'apellido_mat', 'direccion', 'distrito', 'departamento'] as $campo) {
            if (! empty($r['data'][$campo])) {
                $this->nuevoCopro[$campo] = (string) $r['data'][$campo];
                $this->autoCopro[] = $campo;
            }
        }
        // Sexo y estado civil NO se toman de la consulta (25/11): los elige quien registra.
        // Como en Nuevo cliente: la provincia del catálogo arrastra su departamento.
        $ubicada = Ubigeo::buscarProvincia((string) ($r['data']['provincia'] ?? ''));
        if ($ubicada !== null) {
            [$this->nuevoCopro['departamento'], $this->nuevoCopro['provincia']] = $ubicada;
            $this->autoCopro[] = 'provincia';
            $this->autoCopro[] = 'departamento';
        }
        $this->nuevoCopro = Ubigeo::encadenar($this->nuevoCopro);
        $this->coproDocMsg = 'Datos cargados. Verifica y completa lo que falte.';
    }

    /**
     * Crea la persona RELACIONADA (es_relacionado=1: sin expediente, asesor
     * ni capital — no aparece en el listado ni en reportes) y la vincula como
     * copropietaria del vehículo en el mismo paso.
     */
    public function crearYVincularCopro(): void
    {
        $this->autorizarEdicion();
        $vehiculoId = (int) $this->coproVehiculoId;
        Vehiculo::where('client_id', $this->clientId)->findOrFail($vehiculoId);

        $this->nuevoCopro['documento'] = trim($this->nuevoCopro['documento']);
        // En blanco se queda en blanco (normalizar() lo volvería PERUANO): la validación pide elegirla.
        if (filled($this->nuevoCopro['nacionalidad'])) {
            $this->nuevoCopro['nacionalidad'] = Nacionalidades::normalizar($this->nuevoCopro['nacionalidad']);
        }
        $this->nuevoCopro = CorreoEnPartes::completar($this->nuevoCopro);

        // Documento repetido: decir de quién es, no el "ya ha sido registrado" genérico.
        $existente = $this->nuevoCopro['documento'] !== '' ? Client::where('documento', $this->nuevoCopro['documento'])->first() : null;
        if ($existente !== null) {
            $this->addError('nuevoCopro.documento', $existente->id === $this->clientId
                ? $this->avisoTitular()
                : "Ese documento ya tiene ficha: {$existente->fullName()}. Búscalo arriba en vez de crearlo.");

            return;
        }

        $this->validate([
            'nuevoCopro.tipo_documento' => 'required|in:DNI,CE',
            'nuevoCopro.documento' => 'required|string|min:8|max:12|unique:clients,documento',
            'nuevoCopro.nombre' => 'required|string|max:200',
            'nuevoCopro.apellido_pat' => 'required|string|max:100',
            'nuevoCopro.apellido_mat' => 'nullable|string|max:100',
            'nuevoCopro.sexo' => 'required|in:M,F',
            'nuevoCopro.nacionalidad' => 'required|in:'.implode(',', Nacionalidades::OPCIONES),
            'nuevoCopro.ocupacion' => 'required|in:'.implode(',', array_keys(Create::OCUPACIONES)),
            'nuevoCopro.estado_civil' => 'required|in:'.implode(',', array_keys(Create::ESTADOS_CIVILES)),
            'nuevoCopro.direccion' => 'required|string|max:255',
            'nuevoCopro.distrito' => 'required|string|max:100',
            'nuevoCopro.provincia' => 'required|string|max:100',
            'nuevoCopro.departamento' => 'required|string|max:100',
            'nuevoCopro.email' => 'required|email|max:150',
            'nuevoCopro.celular1' => 'required|string|max:20',
        ] + CorreoEnPartes::reglas('nuevoCopro'), [], [
            'nuevoCopro.documento' => 'documento',
            'nuevoCopro.nombre' => 'nombres',
            'nuevoCopro.apellido_pat' => 'apellido paterno',
            'nuevoCopro.email' => 'correo',
            'nuevoCopro.celular1' => 'celular',
            'nuevoCopro.sexo' => 'sexo',
            'nuevoCopro.nacionalidad' => 'nacionalidad',
            'nuevoCopro.estado_civil' => 'estado civil',
        ] + CorreoEnPartes::atributos('nuevoCopro'));

        $copro = Client::create([
            'nombre' => $this->nuevoCopro['nombre'],
            'apellido_pat' => $this->nuevoCopro['apellido_pat'],
            'apellido_mat' => $this->nuevoCopro['apellido_mat'] ?: null,
            'tipo_documento' => $this->nuevoCopro['tipo_documento'],
            'documento' => $this->nuevoCopro['documento'],
            'sexo' => $this->nuevoCopro['sexo'],
            'nacionalidad' => $this->nuevoCopro['nacionalidad'],
            'ocupacion' => $this->nuevoCopro['ocupacion'],
            'estado_civil' => $this->nuevoCopro['estado_civil'],
            'direccion' => $this->nuevoCopro['direccion'],
            'distrito' => mb_strtoupper(trim($this->nuevoCopro['distrito'])),
            'provincia' => mb_strtoupper(trim($this->nuevoCopro['provincia'])),
            'departamento' => mb_strtoupper(trim($this->nuevoCopro['departamento'])),
            'email' => trim($this->nuevoCopro['email']),
            'celular1' => trim($this->nuevoCopro['celular1']),
            'es_relacionado' => true,
            'usuario' => auth()->user()->username ?? auth()->user()->name ?? null,
            'fecha_registro' => now()->toDateString(),
            'headquarter_id' => auth()->user()->headquarter_id ?? 1,
            'status' => 'active',
        ]);

        Audit::log("Creó a {$copro->fullName()} como persona relacionada (alta rápida de copropietario)", $this->client);

        $this->cancelarCrearCopro();
        $this->vincularCopro($vehiculoId, $copro->id);
    }

    /**
     * Botón "Quitar" del copropietario. 10/11/2026 (Antony): con la regla del
     * mismo día, como el resto de eliminar: quien no es director solo quita al
     * que se vinculó HOY (fecha de la fila de cliente_vehiculo); se llama
     * eliminar* para que horario-eliminar.js apague también el botón.
     */
    public function eliminarCopro(int $vehiculoId, int $clientId): void
    {
        $this->autorizarEdicion();
        $v = Vehiculo::where('client_id', $this->clientId)->findOrFail($vehiculoId);
        $copro = Client::find($clientId);

        $vinculo = DB::table('cliente_vehiculo')->where('vehiculo_id', $v->id)->where('client_id', $clientId)->first();
        if (! $vinculo || $this->eliminacionBloqueada($vinculo)) {
            return;
        }

        $v->copropietarios()->detach($clientId);

        Audit::log('Quitó a '.($copro?->fullName() ?? "#{$clientId}")." como copropietario del vehículo {$v->placa}", $this->client);
        $this->msgType = 'ok';
        $this->msg = 'Copropietario retirado del vehículo '.$v->placa.'.';
    }

    /**
     * 20/11/2026 (Antony: "un cliente puede prendar el mismo vehículo si ya ha pagado parte de su
     * préstamo"): un préstamo nuevo vuelve a pedir el vehículo; con esto se dice que lo garantiza uno ya
     * registrado, sin volver a cargarlo.
     */
    public function prendar(int $vehiculoId): void
    {
        $this->autorizarEdicion();
        $vehiculo = Vehiculo::where('client_id', $this->clientId)->noVendidos()->findOrFail($vehiculoId);
        $ruta = RutaExpediente::vehiculosDelPrestamo($this->clientId, $this->prestamo);
        if ($ruta['credito'] === null || ! $ruta['abre']) {
            $this->dispatch('errorAlert', ['message' => 'Primero crea el préstamo: el vehículo se elige para un préstamo activo.']);

            return;
        }

        CreditVehiculo::updateOrCreate(
            ['credit_id' => $ruta['credito'], 'vehiculo_id' => $vehiculo->id],
            ['prendado' => true, 'registrado_por' => auth()->id()]
        );
        $this->msgType = 'ok';
        $this->msg = "El vehículo {$vehiculo->placa} garantiza el préstamo #{$ruta['credito']}.";
        $this->dispatch('expediente-actualizado');
    }

    /** Deshace prendar(): el vehículo deja de garantizar el préstamo (y con él, la confirmación de su GPS). */
    public function quitarPrenda(int $vehiculoId): void
    {
        $this->autorizarEdicion();
        $vehiculo = Vehiculo::where('client_id', $this->clientId)->findOrFail($vehiculoId);
        $credito = RutaExpediente::vehiculosDelPrestamo($this->clientId, $this->prestamo)['credito'];
        if ($credito === null) {
            return;
        }

        CreditVehiculo::where('credit_id', $credito)->where('vehiculo_id', $vehiculo->id)->where('prendado', true)->get()->each->delete();
        $this->msgType = 'ok';
        $this->msg = "El vehículo {$vehiculo->placa} ya no garantiza el préstamo #{$credito}.";
        $this->dispatch('expediente-actualizado');
    }

    /**
     * Abre el formulario "Vendido" del vehículo (04/12/2026, Antony, cliente 1270: vendió su Hiace y el
     * comprador quiere un préstamo con el mismo auto). Lo puede usar cualquiera que edite la ficha.
     */
    public function abrirVenta(int $vehiculoId): void
    {
        $this->autorizarEdicion();
        Vehiculo::where('client_id', $this->clientId)->noVendidos()->findOrFail($vehiculoId);
        $this->vendiendoId = $this->vendiendoId === $vehiculoId ? null : $vehiculoId;
        $this->fechaVenta = now()->toDateString();
        $this->resetErrorBag('fechaVenta');
    }

    public function cancelarVenta(): void
    {
        $this->vendiendoId = null;
        $this->resetErrorBag('fechaVenta');
    }

    /**
     * Marca el vehículo como vendido: queda en la ficha como historial, ya no se ofrece en contratos,
     * préstamos ni GPS, y su placa queda libre para registrarla en la ficha del comprador. No se puede si el
     * cliente o alguno de los copropietarios del vehículo tiene un préstamo activo: el sistema no siempre
     * sabe qué vehículo respalda cada préstamo (los del sistema anterior no lo tienen anotado).
     */
    public function confirmarVenta(): void
    {
        $this->autorizarEdicion();
        $vehiculo = Vehiculo::with('copropietarios')->where('client_id', $this->clientId)->noVendidos()->findOrFail((int) $this->vendiendoId);

        $this->validate(
            ['fechaVenta' => ['required', 'date', 'before_or_equal:today']],
            [
                'fechaVenta.required' => 'Indica el día de la venta.',
                'fechaVenta.date' => 'El día de la venta no es una fecha válida.',
                'fechaVenta.before_or_equal' => 'El día de la venta no puede ser posterior a hoy.',
            ]
        );

        if ($motivo = $this->motivoParaNoVender($vehiculo)) {
            $this->dispatch('errorAlert', ['message' => $motivo]);

            return;
        }

        $vendidoEl = Carbon::parse($this->fechaVenta)->startOfDay();
        $vehiculo->sinAuditoriaAutomatica(fn () => $vehiculo->update(['estado' => 'vendido', 'vendido_el' => $vendidoEl]));
        Audit::log("Marcó como vendido el vehículo {$vehiculo->placa} (vendido el {$vendidoEl->format('d/m/Y')})", $vehiculo, [
            'antes' => ['estado' => 'activo'],
            'despues' => ['estado' => 'vendido', 'vendido_el' => $vendidoEl->toDateString()],
        ]);

        $this->vendiendoId = null;
        $this->limpiarFormulario();
        $this->msgType = 'ok';
        $this->msg = "Vehículo {$vehiculo->placa} marcado como vendido. Su placa ya se puede registrar en la ficha del comprador.";
        $this->dispatch('expediente-actualizado');
    }

    /** Deshace la venta, salvo que la placa ya se haya registrado en otra ficha. */
    public function deshacerVenta(int $vehiculoId): void
    {
        $this->autorizarEdicion();
        $vehiculo = Vehiculo::where('client_id', $this->clientId)->where('estado', 'vendido')->findOrFail($vehiculoId);

        if ($registrada = PlacaRegistrada::buscar((string) $vehiculo->placa, $vehiculo->id)) {
            $this->dispatch('errorAlert', ['message' => "No se puede deshacer: la placa {$vehiculo->placa} ya está registrada en el cliente {$registrada['cliente']}."]);

            return;
        }

        $antes = $vehiculo->vendido_el?->toDateString();
        $vehiculo->sinAuditoriaAutomatica(fn () => $vehiculo->update(['estado' => 'activo', 'vendido_el' => null]));
        Audit::log("Deshizo la venta del vehículo {$vehiculo->placa}", $vehiculo, [
            'antes' => ['estado' => 'vendido', 'vendido_el' => $antes],
            'despues' => ['estado' => 'activo'],
        ]);

        $this->msgType = 'ok';
        $this->msg = "Se deshizo la venta del vehículo {$vehiculo->placa}.";
        $this->dispatch('expediente-actualizado');
    }

    /** Por qué el vehículo no se puede marcar como vendido; null si se puede. */
    private function motivoParaNoVender(Vehiculo $vehiculo): ?string
    {
        $activo = Credit::activo()->where('client_id', $this->clientId)->orderBy('id')->value('id');
        if ($activo !== null) {
            return "No se puede marcar como vendido: el cliente tiene el préstamo #{$activo} activo.";
        }

        foreach ($vehiculo->copropietarios as $copropietario) {
            $activo = Credit::activo()->where('client_id', $copropietario->id)->orderBy('id')->value('id');
            if ($activo !== null) {
                return "No se puede marcar como vendido: el copropietario {$copropietario->fullName()} tiene el préstamo #{$activo} activo.";
            }
        }

        $prendado = CreditVehiculo::where('vehiculo_id', $vehiculo->id)
            ->whereHas('credit', fn ($q) => $q->where('situacion', 'Activo'))
            ->value('credit_id');
        if ($prendado !== null) {
            return "No se puede marcar como vendido: garantiza el préstamo #{$prendado}, que está activo.";
        }

        return null;
    }

    private function autorizarEdicion(): void
    {
        abort_unless($this->puedeEditar, 403, 'Tu rol no permite editar vehículos.');
    }

    private function limpiarFormulario(): void
    {
        $this->reset(['placa', 'marca', 'modelo', 'nro_motor', 'nro_serie', 'categoria',
            'anio_modelo', 'carroceria', 'color', 'combustible', 'valor', 'editandoId', 'creando', 'autoCampos', 'placaRegistrada']);
        $this->resetErrorBag();
    }

    public function render()
    {
        $term = trim($this->buscarCopro);
        $candidatos = ($this->coproVehiculoId !== null && mb_strlen($term) >= 2)
            ? Client::active()
                ->whereKeyNot($this->clientId)
                ->where(function ($q) use ($term) {
                    $q->where('documento', 'like', "%{$term}%")
                        ->orWhereRaw("CONCAT_WS(' ', apellido_pat, apellido_mat, nombre) LIKE ?", ["%{$term}%"])
                        ->orWhereRaw("CONCAT_WS(' ', nombre, apellido_pat, apellido_mat) LIKE ?", ["%{$term}%"]);
                })
                ->orderBy('apellido_pat')
                ->limit(10)
                ->get()
            : collect();

        return view('livewire.clients.vehiculos', [
            // 20/11: qué vehículos son del préstamo de la ruta (los pasos son de cada préstamo).
            'ruta' => RutaExpediente::vehiculosDelPrestamo($this->clientId, $this->prestamo),
            // 04/12: los vendidos al final, como historial.
            'listado' => Vehiculo::with('copropietarios')->where('client_id', $this->clientId)
                ->orderByRaw("estado = 'vendido'")->orderBy('id')->get(),
            'coproCandidatos' => $candidatos,
            // Sin resultados porque lo buscado es el propio titular: avisar en vez de ofrecer "crear persona".
            'coproAvisoTitular' => $this->coproVehiculoId !== null && $candidatos->isEmpty() && $this->buscaAlTitular($term)
                ? $this->avisoTitular() : null,
        ]);
    }
}
