<?php

namespace App\Livewire\Clients;

use App\Models\Client;
use App\Models\Credit;
use App\Models\User;
use App\Support\Audit;
use App\Support\Auditoria\ConCapturaDeAuditoria;
use App\Support\ConReglasDeEliminacion;
use App\Support\CorreoEnPartes;
use App\Support\Documentos\Nacionalidades;
use App\Support\Ubigeo;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

class Edit extends Component
{
    use ConCapturaDeAuditoria;
    use ConReglasDeEliminacion;

    public Client $client;

    public int $clientId;

    // ── Campos editables (homologados a clienteedit.php) ──
    public string $apellido_pat = '';

    public string $apellido_mat = '';

    public string $nombre = '';

    public string $tipo_documento = 'DNI'; // readonly display

    public string $documento = '';

    public ?string $fecha_nacimiento = null;

    public string $sexo = '';

    public string $status = 'active';

    public ?string $direccion = null;

    /**
     * Datos que el contrato exige y que hasta ahora solo se capturaban en el
     * alta: si el asesor se equivocaba, el guard de emisión bloqueaba el
     * contrato sin darle forma de corregirlo desde la UI.
     */
    public ?string $distrito = null;

    public string $provincia = 'Lima';

    public ?string $departamento = null;

    /** Misma cascada de ubigeo que en Create (ver el comentario de allá). */
    public function updatedDepartamento(): void
    {
        $this->departamento = Ubigeo::resolverDepartamento($this->departamento) ?? $this->departamento;
        if (Ubigeo::resolverProvincia($this->departamento, $this->provincia) === null) {
            $this->provincia = Ubigeo::provinciasDe($this->departamento)[0] ?? $this->provincia;
            $this->updatedProvincia();
        }
    }

    public function updatedProvincia(): void
    {
        // Provincia de OTRO departamento (la API o un set directo la mandan
        // antes que el departamento): arrastra a su departamento y normaliza.
        if (Ubigeo::resolverProvincia($this->departamento, $this->provincia) === null) {
            $ubicada = Ubigeo::buscarProvincia($this->provincia);
            if ($ubicada !== null) {
                [$this->departamento, $this->provincia] = $ubicada;
            }
        } else {
            $this->provincia = Ubigeo::resolverProvincia($this->departamento, $this->provincia);
        }

        // El distrito se conserva si pertenece a la nueva provincia; si la
        // provincia quedo fuera del catalogo (historico) no se toca nada.
        $distritos = Ubigeo::distritosDe($this->departamento, $this->provincia);
        if (filled($this->distrito) && $distritos !== []) {
            $enCatalogo = collect($distritos)
                ->contains(fn ($d) => mb_strtoupper($d) === mb_strtoupper(trim((string) $this->distrito)));
            if (! $enCatalogo) {
                $this->distrito = null;
            }
        }
    }

    public ?string $nacionalidad = null;

    public string $email = '';

    public string $ocupacion = 'transportista';

    public string $estado_civil = '';

    public ?string $referencia = null;

    public ?string $giro = null;            // Legacy: telefono1 → giro

    public $capital = null;                 // Capital declarado (línea de crédito = 25%)

    public ?string $telefono_secundario = null; // Legacy: telefono2

    public ?string $celular1 = null;

    public ?string $celular2 = null;

    public ?string $zona = null;            // Legacy: T.Crédito

    /** Pestaña activa del card: 'datos' | 'vehiculos' | 'adjuntos' (28/08). */
    #[Url(as: 'tab', except: 'datos')]
    public string $tab = 'datos';

    /**
     * 20/11/2026: préstamo cuyo paso a paso muestra la ruta del expediente ('' = el de la ruta). Va en la
     * URL para poder enlazar "los pasos de este préstamo" desde cualquier pantalla; texto porque llega de ahí.
     */
    #[Url(as: 'prestamo', except: '')]
    public string $prestamo = '';

    public ?int $asesor_id = null;

    // ── Permisos cacheados ──
    public bool $puedeEditarIdentidad = false;

    public bool $puedeGuardar = true;

    public bool $tieneCreditosVigentes = false;

    public $asesores;

    protected function rules(): array
    {
        $isRuc = $this->tipo_documento === 'RUC';

        return [
            'nombre' => 'required|string|max:200',
            'apellido_pat' => $isRuc ? 'nullable|string|max:100' : 'required|string|max:100',
            'apellido_mat' => 'nullable|string|max:100',
            'documento' => 'required|string|max:20|unique:clients,documento,'.$this->clientId,
            'fecha_nacimiento' => 'nullable|date',
            // 25/11 (Antony): sexo, nacionalidad y estado civil ya no se rellenan con un valor por defecto.
            // La empresa no los tiene, y el sexo solo lo exige a quien puede editarlo (identidad).
            'sexo' => ($isRuc || ! $this->puedeEditarIdentidad) ? 'nullable|in:M,F' : 'required|in:M,F',
            'status' => 'required|in:active,inactive',
            'direccion' => 'nullable|string|max:255',
            'distrito' => 'nullable|string|max:100',
            'provincia' => 'required|string|max:100',
            'departamento' => 'nullable|string|max:100',
            // Acepta las opciones vigentes y el valor histórico ya guardado
            'nacionalidad' => 'nullable|string|in:'.implode(',', Nacionalidades::paraValor($this->nacionalidad)),
            'email' => 'nullable|email|max:150',
            'ocupacion' => 'required|string|max:100',
            'estado_civil' => $isRuc ? 'nullable|string|max:100' : 'required|string|max:100',
            'referencia' => 'nullable|string|max:255',
            'giro' => 'nullable|string|max:100',
            'capital' => 'nullable|numeric|min:0',
            'telefono_secundario' => 'nullable|string|max:20',
            'celular1' => 'nullable|string|max:20',
            'celular2' => 'nullable|string|max:20',
            // Acepta las opciones vigentes y el valor histórico ya guardado
            'zona' => 'nullable|string|max:100',
            'asesor_id' => 'nullable|exists:users,id',
        ];
    }

    public function mount(int $id): void
    {
        $this->client = Client::findOrFail($id);

        // Analista (scope-propio): solo SUS clientes
        abort_if(
            (auth()->user()?->can('clientes.scope-propio') ?? false)
            && (int) $this->client->asesor_id !== (int) auth()->id(),
            403, 'Este cliente no pertenece a tu cartera.'
        );
        $this->clientId = $id;

        $user = auth()->user();
        $this->puedeEditarIdentidad = $user?->can('clientes.editar-identidad') ?? false;
        // Quien tiene scope propio (analista, cobranzas) puede ver pero no guardar cambios.
        $this->puedeGuardar = ! ($user?->can('clientes.scope-propio') ?? false);

        $this->tieneCreditosVigentes = Credit::where('client_id', $id)
            ->where('situacion', 'Activo')
            ->exists();

        $this->asesores = User::query()
            ->where('status', 'active')
            ->orderBy('name')
            ->get(['id', 'name']);

        $c = $this->client;
        $this->apellido_pat = (string) ($c->apellido_pat ?? '');
        $this->apellido_mat = (string) ($c->apellido_mat ?? '');
        $this->nombre = (string) ($c->nombre ?? '');
        $this->tipo_documento = $c->tipo_documento ?? 'DNI';
        $this->documento = (string) ($c->documento ?? '');
        $this->fecha_nacimiento = $c->fecha_nacimiento?->format('Y-m-d');
        $this->sexo = in_array($c->sexo, ['M', 'F'], true) ? $c->sexo : '';
        $this->status = $c->status ?? 'active';
        $this->direccion = $c->direccion;
        $this->distrito = $c->distrito;
        // Resolución case-insensitive al catálogo ("LIMA" migrado → "Lima");
        // un valor histórico fuera del catálogo se conserva tal cual. Sin
        // departamento guardado (la migración lo deja NULL) hereda el de la
        // provincia: lo que muestra el select es lo que se guardará.
        $depGuardado = Ubigeo::resolverDepartamento($c->departamento) ?? $c->departamento;
        $ubicada = Ubigeo::buscarProvincia($c->provincia);
        $this->departamento = $depGuardado ?: ($ubicada[0] ?? 'Lima');
        $this->provincia = Ubigeo::resolverProvincia($this->departamento, $c->provincia)
            ?? ($c->provincia ?: 'Lima');
        $this->nacionalidad = filled($c->nacionalidad) ? (string) $c->nacionalidad : '';
        $this->email = (string) ($c->email ?? '');
        $this->ocupacion = filled($c->ocupacion) ? (string) $c->ocupacion : 'transportista';
        $this->estado_civil = (string) ($c->estado_civil ?? '');
        $this->referencia = $c->referencia;
        $this->giro = $c->giro;
        $this->capital = $c->capital;
        // Legacy ntelefono2 → en nuestro modelo no había exacto; usamos telefono_contacto como almacén
        $this->telefono_secundario = $c->telefono_contacto;
        $this->celular1 = $c->celular1;
        $this->celular2 = $c->celular2;
        $this->zona = $c->zona;
        $this->asesor_id = $c->asesor_id;
    }

    public function update(): void
    {
        if (! $this->puedeGuardar) {
            $this->dispatch('errorAlert', ['message' => 'No tienes permiso para guardar.']);

            return;
        }

        // El select manda el valor exacto, pero la ficha puede venir de una
        // migración o de un import con otra caja: normalizar antes de validar
        // evita rechazar 'peruano' por una diferencia de mayúsculas.
        if (filled($this->nacionalidad)) {
            $this->nacionalidad = Nacionalidades::normalizar($this->nacionalidad);
        }

        $this->validate();

        $data = [
            // Identidad: solo si SuperUsuario puede editar
            'apellido_pat' => $this->puedeEditarIdentidad ? $this->apellido_pat : $this->client->apellido_pat,
            'apellido_mat' => $this->puedeEditarIdentidad ? $this->apellido_mat : $this->client->apellido_mat,
            'nombre' => $this->puedeEditarIdentidad ? $this->nombre : $this->client->nombre,
            'documento' => $this->puedeEditarIdentidad ? $this->documento : $this->client->documento,

            // Obs. 6.1 del Área Legal (29/09): sexo, nacimiento y nacionalidad
            // van con la identidad (solo SuperUsuario); la vista los bloquea y
            // aquí se ignora lo que llegue de todos modos.
            'fecha_nacimiento' => $this->puedeEditarIdentidad ? $this->fecha_nacimiento : $this->client->fecha_nacimiento,
            'sexo' => $this->puedeEditarIdentidad ? ($this->sexo ?: null) : $this->client->sexo,
            'nacionalidad' => $this->puedeEditarIdentidad
                ? (filled($this->nacionalidad) ? $this->nacionalidad : null)
                : $this->client->nacionalidad,

            // Resto editables por todos (excepto Asesor que ni siquiera ve el botón)
            'direccion' => $this->direccion,
            'distrito' => $this->distrito,
            'provincia' => $this->provincia,
            'departamento' => $this->departamento,
            'email' => trim($this->email) ?: null,
            'ocupacion' => $this->ocupacion,
            'estado_civil' => $this->estado_civil ?: null,
            'referencia' => $this->referencia,
            'giro' => $this->giro,
            'capital' => $this->capital !== null && $this->capital !== '' ? $this->capital : null,
            'telefono_contacto' => $this->telefono_secundario,
            'celular1' => $this->celular1,
            'celular2' => $this->celular2,
            'zona' => $this->zona,
            'asesor_id' => $this->asesor_id,
            'updated_at' => now(),
        ];

        // Estado: solo si NO hay créditos vigentes (igual que legacy)
        if (! $this->tieneCreditosVigentes) {
            $data['status'] = $this->status;
        }

        // 15/10: las coordenadas de Casa/Negocio se borran desde la pestaña GPS (client_ubicaciones), ya no desde aquí.

        $this->client->update($data);

        // 04/12/2026 (Antony, ficha 35: "al editar te redirige a la lista de clientes; se debería quedar ahí con una
        // notificación de que se guardó"): se queda en la ficha y avisa. La ruta del expediente se recalcula.
        $this->dispatch('successAlert', ['message' => 'Cliente actualizado correctamente.']);
        $this->dispatch('expediente-actualizado');
    }

    public function questionDelete(int $id): void
    {
        if ($this->eliminacionBloqueada($this->client)) {
            return;
        }
        $this->dispatch('questionDelete', [
            'id' => $id,
            'role' => 'cliente',
            'name' => trim($this->client->fullName().' (exp. '.$this->client->expediente.')'),
            'accion' => 'desactivar',
            'nota' => 'La ficha y su historial se conservan.',
        ]);
    }

    /**
     * 10/10: se registró un préstamo desde la pestaña Préstamos de esta misma
     * ficha. El cliente ya tiene crédito vigente: el Estado deja de editarse.
     */
    #[On('prestamo-creado')]
    public function alCrearPrestamo(int $id): void
    {
        $this->tieneCreditosVigentes = true;
        // 20/11: el paso a paso pasa a ser el del préstamo recién creado.
        $this->prestamo = (string) $id;
    }

    #[On('register_destroy')]
    public function destroy(int $id): void
    {
        // register_destroy es global y la ficha lleva componentes anidados: solo vale el id del propio
        // cliente (el botón Desactivar siempre manda $clientId). Con el id de un adjunto daba 404 y, de
        // coincidir con el de otro cliente, lo habría desactivado (24/11/2026, Trello #141).
        if ($id !== $this->clientId) {
            return;
        }

        $client = Client::findOrFail($id);
        if ($this->eliminacionBloqueada($client)) {
            return;
        }
        $client->sinAuditoriaAutomatica(fn () => $client->update(['status' => 'inactive']));
        Audit::log("Desactivó el cliente #{$id}");
        session()->flash('client_success', 'Cliente desactivado correctamente.');
        $this->redirectRoute('clients.index');
    }

    // ── Copropietarios (10/10, Antony): acordeón en la pestaña Datos con un formulario
    //    para editar SOLO los datos que piden los documentos (contrato / anexos). ──

    /** Copropietario con el formulario abierto (null = ninguno). */
    public ?int $coproAbierto = null;

    /** @var array<string, mixed> */
    public array $coproForm = [];

    public const COPRO_CAMPOS = [
        'tipo_documento', 'documento', 'nombre', 'apellido_pat', 'apellido_mat', 'sexo', 'nacionalidad',
        'ocupacion', 'estado_civil', 'direccion', 'distrito', 'provincia', 'departamento', 'email', 'celular1',
    ];

    /** Abre (o cierra, si ya estaba abierto) el formulario de ese copropietario con sus datos. */
    public function abrirCopro(int $id): void
    {
        if ($this->coproAbierto === $id) {
            $this->cancelarCopro();

            return;
        }
        $persona = $this->copropietario($id);
        if (! $persona) {
            return;
        }
        $this->coproForm = collect(self::COPRO_CAMPOS)->mapWithKeys(fn ($c) => [$c => (string) ($persona->{$c} ?? '')])->all();
        // 25/11 (Antony): sexo, nacionalidad y estado civil que la ficha no tiene quedan en blanco, para elegirlos.
        $this->coproForm['nacionalidad'] = filled($this->coproForm['nacionalidad']) ? Nacionalidades::normalizar($this->coproForm['nacionalidad']) : '';
        // Fichas migradas traen otra caja ("Lima", "Transportista"): se ajustan a las claves de los selects.
        $this->coproForm['ocupacion'] = mb_strtolower($this->coproForm['ocupacion']);
        $this->coproForm['estado_civil'] = mb_strtolower($this->coproForm['estado_civil']);
        // 05/11 (Trello, tarjeta 4): ubigeo con el catálogo de Nuevo cliente (Lima si la ficha no lo
        // tiene) y el correo en dos partes. La provincia ya no se limita a Lima o Callao.
        $this->coproForm['departamento'] = $this->coproForm['departamento'] ?: 'Lima';
        $this->coproForm['provincia'] = $this->coproForm['provincia'] ?: 'Lima';
        $this->coproForm = CorreoEnPartes::partir($this->coproForm['email']) + Ubigeo::encadenar($this->coproForm);
        foreach (['ocupacion' => Create::OCUPACIONES, 'estado_civil' => Create::ESTADOS_CIVILES] as $campo => $opciones) {
            if (! array_key_exists($this->coproForm[$campo], $opciones) && ! ($campo === 'estado_civil' && $this->coproForm[$campo] === '')) {
                $this->coproForm[$campo] = array_key_first($opciones);
            }
        }
        $this->coproAbierto = $id;
        $this->resetErrorBag();
    }

    public function cancelarCopro(): void
    {
        $this->coproAbierto = null;
        $this->coproForm = [];
        $this->resetErrorBag();
    }

    /** Cascada Departamento → Provincia → Distrito del copropietario (Trello, tarjeta 4). */
    public function updatedCoproForm(mixed $valor, ?string $clave = null): void
    {
        // Sin clave se cambió el arreglo entero: solo se normaliza.
        if ($clave === null || in_array($clave, ['departamento', 'provincia'], true)) {
            $this->coproForm = Ubigeo::encadenar($this->coproForm, $clave);
        }
    }

    public function guardarCopro(): void
    {
        if (! $this->puedeGuardar) {
            $this->dispatch('errorAlert', ['message' => 'No tienes permiso para guardar.']);

            return;
        }
        $persona = $this->coproAbierto ? $this->copropietario($this->coproAbierto) : null;
        if (! $persona) {
            $this->cancelarCopro();

            return;
        }
        // Identidad: la edita quien tiene el permiso, o cualquiera si es persona relacionada
        // (alta rápida); si es un cliente titular, se respeta lo que tiene en su ficha.
        $identidad = $this->puedeEditarIdentidad || $persona->es_relacionado;
        if (! $identidad) {
            foreach (['tipo_documento', 'documento', 'nombre', 'apellido_pat', 'apellido_mat', 'sexo', 'nacionalidad'] as $c) {
                $this->coproForm[$c] = (string) ($persona->{$c} ?? '');
            }
        }
        $this->coproForm['documento'] = trim((string) ($this->coproForm['documento'] ?? ''));
        if (filled($this->coproForm['nacionalidad'] ?? null)) {
            $this->coproForm['nacionalidad'] = Nacionalidades::normalizar((string) $this->coproForm['nacionalidad']);
        }
        $this->coproForm = CorreoEnPartes::completar($this->coproForm);

        $this->validate([
            'coproForm.tipo_documento' => 'required|in:DNI,CE,RUC',
            'coproForm.documento' => ['required', 'string', 'min:8', 'max:12', Rule::unique('clients', 'documento')->ignore($persona->id)],
            'coproForm.nombre' => 'required|string|max:200',
            'coproForm.apellido_pat' => 'required|string|max:100',
            'coproForm.apellido_mat' => 'nullable|string|max:100',
            'coproForm.sexo' => 'required|in:M,F',
            'coproForm.nacionalidad' => 'required|in:'.implode(',', Nacionalidades::OPCIONES),
            'coproForm.ocupacion' => 'required|in:'.implode(',', array_keys(Create::OCUPACIONES)),
            'coproForm.estado_civil' => 'required|in:'.implode(',', array_keys(Create::ESTADOS_CIVILES)),
            'coproForm.direccion' => 'required|string|max:255',
            'coproForm.distrito' => 'required|string|max:100',
            'coproForm.provincia' => 'required|string|max:100',
            'coproForm.departamento' => 'required|string|max:100',
            'coproForm.email' => 'required|email|max:150',
            'coproForm.celular1' => 'required|string|max:20',
        ] + CorreoEnPartes::reglas('coproForm'), [], [
            'coproForm.documento' => 'documento', 'coproForm.nombre' => 'nombres', 'coproForm.apellido_pat' => 'apellido paterno',
            'coproForm.email' => 'correo', 'coproForm.celular1' => 'celular', 'coproForm.direccion' => 'dirección',
            'coproForm.distrito' => 'distrito', 'coproForm.provincia' => 'provincia', 'coproForm.departamento' => 'departamento',
        ] + CorreoEnPartes::atributos('coproForm'));

        $datos = Arr::only($this->coproForm, self::COPRO_CAMPOS);
        $datos['apellido_mat'] = $datos['apellido_mat'] ?: null;
        $datos['distrito'] = mb_strtoupper(trim($datos['distrito']));
        $datos['provincia'] = mb_strtoupper(trim($datos['provincia']));
        $datos['departamento'] = mb_strtoupper(trim($datos['departamento']));
        $datos['email'] = trim($datos['email']);
        $datos['celular1'] = trim($datos['celular1']);

        $persona->sinAuditoriaAutomatica(fn () => $persona->update($datos));
        Audit::log("Editó los datos de {$persona->fresh()->fullName()} (copropietario) desde la ficha del cliente #{$this->clientId}", $persona, ['cambios' => $datos]);

        $this->cancelarCopro();
        $this->dispatch('successAlert', ['message' => 'Datos del copropietario guardados.']);
    }

    private function copropietario(int $id): ?Client
    {
        return $this->client->vehiculos()->with('copropietarios')->get()
            ->flatMap(fn ($v) => $v->copropietarios)
            ->firstWhere('id', $id);
    }

    public function render()
    {
        return view('livewire.clients.edit', [
            'copropietarios' => $this->client->copropietariosConPlacas(),
            'copropiedades' => $this->client->vehiculosCompartidos()->exists() ? $this->client->copropiedades() : collect(),
        ]);
    }
}
