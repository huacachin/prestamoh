<?php

namespace App\Livewire\Payments;

use App\Livewire\Cash\Concerns\SavesExpenseAttachments;
use App\Models\Credit;
use App\Models\CreditInstallment;
use App\Models\Expense;
use App\Models\MassDeletion;
use App\Models\Payment;
use App\Services\Payments\MotorPagos;
use App\Services\Printing\TicketPrinter;
use App\Support\AbonosPorCuota;
use App\Support\Audit;
use App\Support\Auditoria\ConCapturaDeAuditoria;
use App\Support\CancelacionHastaCuota;
use App\Support\ConSubidaDeArchivos;
use App\Support\MoraExonerada;
use App\Support\MoraPagada;
use App\Support\PagosAUnaFecha;
use App\Support\RecibosCuota;
use App\Support\RegresaAlExpediente;
use App\Support\RotuloCuotas;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

class Create extends Component
{
    use ConCapturaDeAuditoria;
    use ConSubidaDeArchivos;
    use RegresaAlExpediente;
    use SavesExpenseAttachments;

    public ?Credit $credit = null;

    public string $fecpag = '';

    public $monto = null;         // editable, sin tipo estricto (admite "")

    public bool $ckmora = false;

    public bool $cancel = false;

    public ?string $latitud = null;

    public ?string $longitud = null;

    // Inputs adicionales del legacy
    public $impointe2 = null;     // editable

    public $impomora = null;      // editable

    public ?string $obs = null;

    public $idpre = null;         // editable, ?int da problemas con select vacío

    // Total Mora editable (override) — solo roles con permiso 'pagos.mora-manual'.
    // null = usar la mora auto-calculada; valor numérico = reemplaza la mora a cobrar.
    public $moraManual = null;

    // Motivo del ajuste. Obligatorio cuando el override CAMBIA el monto: sin él
    // el cobro no se confirma. Queda en `mora_overrides` + auditoría, para que
    // toda rebaja de mora tenga responsable y explicación.
    public ?string $moraMotivo = 'Mora exonerada'; // pre-escrito, editable

    // Fecha "Calcular al" de las tarjetas de escenario (simulador de cotización).
    public string $fecsim = '';

    // Opciones de la tarjeta "Cancelar crédito" (solo afectan la cotización)
    /**
     * Respuesta del cajero cuando el cobro liquida el crédito: '' | 'si' | 'no'.
     *
     * El switch "Cancelado" se marca a mano y nada avisaba si se cobraba la
     * totalidad con el switch apagado: el crédito quedaba Vigente pese a estar
     * pagado. Con esto, un cobro que cubre el total no se puede confirmar sin
     * decidir explícitamente si el crédito se cierra o sigue.
     */
    public string $decisionTotal = '';

    /**
     * MODO ESTRICTO al cancelar (09/09, regla de Antony): al cancelar se cobra
     * SOLO lo necesario (capital pendiente + interés a la fecha). Si el cajero
     * tecleó de más, el monto se ajusta a esa cifra y aquí se guarda lo que
     * había tecleado, para avisarle y para devolvérselo si vuelve a "No".
     * Antes, todo excedente se absorbía como interés (y si el monto traía la
     * mora, esta se cobraba dos veces).
     */
    public ?string $montoTecleado = null;

    // Exoneración al cancelar (desglosada 26/08): cada mora tiene su switch.
    // Solo actúan con el crédito cancelándose; exigen motivo (bitácora).
    public bool $quitarMora = false;        // exonera la mora vigente (días × tarifa)

    public bool $quitarMoraAcum = false;    // exonera la mora acumulada (exonerada histórica)

    public string $condonarMotivo = 'Mora exonerada'; // pre-escrito, editable

    public bool $cancelUltimaCuota = false; // interés de todo el cronograma, no solo a la fecha

    /**
     * "Calcular cancelación" (23/10, Antony): hasta qué cuota se cobra el interés
     * al cancelar (App\Support\CancelacionHastaCuota). Null = cancelación normal.
     * Solo la fija aplicarCancelacion(); el navegador no puede cambiarla. Vale
     * mientras el Monto a Pagar sea el de la fórmula (teclear otro, "elegir
     * cuotas" o Interés completo la borran); con Cancelado apagado o "No,
     * dejarlo vigente" el monto se cobra como pago normal y nada se exonera.
     */
    #[Locked]
    public ?int $cancelHasta = null;

    /**
     * El Monto a Pagar es el de cancelar hoy (capital + interés a la fecha) que puso la pestaña
     * "Cancelación" en un crédito sin la fórmula por cuota (mensual de una cuota, 06/11, crédito
     * 28732). Como con $cancelHasta, el crédito queda vigente.
     */
    #[Locked]
    public bool $montoDeCancelacion = false;

    /** @var array<string, mixed>|false|null  false = aún sin calcular en esta petición */
    private array|false|null $planCancelacionCache = false;

    // Vista previa del recibo que se muestra en el modal de confirmación
    // ANTES de registrar el cobro. Vacío = no hay nada que confirmar.
    public array $preview = [];

    // Último cobro registrado (mass_deletions.id), para reimprimir su ticket.
    public ?int $lastTicketId = null;

    // Aviso discreto post-cobro: ['numero' => '119695', 'total' => 283.40].
    public array $ultimoCobro = [];

    // ── Método de pago (efectivo | deposito) ───────────────────────────
    // Si es depósito, al cobrar se genera AUTOMÁTICAMENTE el egreso de caja
    // "Dep. {Banco} {Cuenta} {Cliente} ({Canal})" con los MISMOS campos que
    // los egresos manuales (caja 1, Otros, reason Banco, GUIA, Voucher) para
    // que todos los reportes lo levanten sin cambios, vinculado al cobro
    // via expenses.mass_deletion_id (la reversa lo elimina).
    public string $metodoPago = 'efectivo';

    public string $depBanco = 'Bcp';

    public string $depCuenta = 'Guilmer';

    public string $depCuentaOtra = '';

    public string $depCanal = 'Yape';

    public string $depFecha = '';

    /** Foto del voucher (opcional); queda adjunta al egreso generado. */
    public $voucherFoto = null;

    public const DEP_BANCOS = ['Bcp', 'Interbank', 'Bbva', 'Banco de la Nación'];

    /** Cuentas receptoras del depósito. 16/10/2026 (Antony): solo Guilmer y Corhuac; fuera Flores, Centeno, Rosales, Malpartida, Ramos y Otra. */
    public const DEP_CUENTAS = ['Guilmer', 'Corhuac'];

    public const DEP_CANALES = ['Yape', 'Trans.', 'Ag.', 'Plin'];

    /** Id del egreso generado en el último cobro (para adjuntar el voucher). */
    public ?int $egresoCreadoId = null;

    /**
     * Descripción estandarizada del egreso por depósito — el mismo formato
     * que el personal digitaba a mano: "Dep. Bcp Guilmer Machaca Cabrera
     * Helen Janeth (Yape)" (+ dd/mm si el depósito fue otro día).
     */
    private function descripcionEgresoDeposito(): string
    {
        $cuenta = $this->depCuenta === 'Otra' ? trim($this->depCuentaOtra) : $this->depCuenta;
        $cli = $this->credit?->client;
        $nombre = $cli
            ? trim(($cli->apellido_pat ?? '').' '.($cli->apellido_mat ?? '').' '.($cli->nombre ?? ''))
            : '';

        $txt = trim("Dep. {$this->depBanco} {$cuenta} {$nombre} ({$this->depCanal})");
        if ($this->depFecha !== '' && $this->depFecha !== $this->fecpag) {
            $txt .= ' '.Carbon::parse($this->depFecha)->format('d/m');
        }

        return $txt;
    }

    /** "Licet Tafur Collantes" → "Licet T." (formato del campo Respons.). */
    private function nombreCortoUsuario(): string
    {
        $partes = preg_split('/\s+/', trim((string) auth()->user()?->name));
        $corto = $partes[0] ?? '';
        if (isset($partes[1]) && $partes[1] !== '') {
            $corto .= ' '.mb_strtoupper(mb_substr($partes[1], 0, 1)).'.';
        }

        return $corto;
    }

    public function mount(?int $creditId = null)
    {
        $this->fecpag = now()->format('Y-m-d');
        $this->fecsim = now()->format('Y-m-d');

        if ($creditId) {
            $this->credit = Credit::with(['client.asesor:id,name', 'installments' => fn ($q) => $q->orderBy('num_cuota')])
                ->find($creditId);

            if ($this->credit) {
                // Analista (scope-propio): solo SUS créditos
                if ((auth()->user()?->can('clientes.scope-propio') ?? false)
                    && $this->credit?->client?->asesor_id !== auth()->id()) {
                    abort(403, 'Solo puedes ver tus propios créditos.');
                }

                $this->autoCorrectCentavos();
                $this->ajusteInteresUltimaCuotaDiario(); // C13
                $this->credit->refresh();
                $this->credit->load(['installments' => fn ($q) => $q->orderBy('num_cuota')]);
            }
        }
    }

    /**
     * C13 — Réplica del ajuste legacy en pagossmasivo.php (L743–754).
     * Tipo Diario (4) con fecha_prestamo > 2021-10-06: la última cuota recibe el
     * residual del interés total dividido entre 22 cuotas-base × 1.
     */
    /**
     * Crédito de cuota uniforme (nuevo esquema): capital/interés repartidos al
     * céntimo y redondeo a 0.10 guardado en importe_excedente. Los correctores
     * legacy de centavos NO deben tocar estos cronogramas.
     */
    private function esCuotaUniforme(): bool
    {
        return DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('importe_excedente', '>', 0)
            ->exists();
    }

    private function ajusteInteresUltimaCuotaDiario(): void
    {
        if ((int) $this->credit->tipo_planilla !== 4) {
            return;
        }
        if ($this->esCuotaUniforme()) {
            return;
        }
        if (! $this->credit->fecha_prestamo) {
            return;
        }
        if (Carbon::parse($this->credit->fecha_prestamo)->lte(Carbon::parse('2021-10-06'))) {
            return;
        }

        $importe = (float) $this->credit->importe;
        $interesPct = (float) $this->credit->interes;
        $interesT = round(($importe * $interesPct) / 100, 2);
        $interesC = round($interesT / 22, 2);
        $interesCu = round($interesC * 21, 2);
        $interesUC = round($interesT - $interesCu, 2);

        $maxIns = DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('importe_cuota', '>', 0)
            ->orderByDesc('id')->first();

        if ($maxIns && abs((float) $maxIns->importe_interes - $interesUC) > 0.01) {
            DB::table('credit_installments')
                ->where('id', $maxIns->id)
                ->update(['importe_interes' => $interesUC]);
        }
    }

    private function autoCorrectCentavos(): void
    {
        if ($this->esCuotaUniforme()) {
            return; // el cronograma uniforme ya cuadra al céntimo
        }

        $importeTotal = (float) $this->credit->importe;
        $interesTotal = round($importeTotal * (float) $this->credit->interes / 100, 2);

        if ((int) $this->credit->tipo_planilla === 3) {
            $interesTotal *= (int) $this->credit->cuotas;
        }

        $sums = DB::table('credit_installments')->where('credit_id', $this->credit->id)
            ->selectRaw('SUM(importe_cuota) as cuo, SUM(importe_interes) as inte')->first();

        $diffCuota = round($importeTotal - (float) $sums->cuo, 2);
        $diffInte = round($interesTotal - (float) $sums->inte, 2);

        if ($diffCuota > 0 || $diffInte > 0) {
            $lastIns = DB::table('credit_installments')->where('credit_id', $this->credit->id)->orderByDesc('id')->first();
            if ($lastIns) {
                $update = [];
                if ($diffCuota > 0) {
                    $update['importe_cuota'] = $lastIns->importe_cuota + $diffCuota;
                }
                if ($diffInte > 0) {
                    $update['importe_interes'] = $lastIns->importe_interes + $diffInte;
                }
                if (! empty($update)) {
                    DB::table('credit_installments')->where('id', $lastIns->id)->update($update);
                }
            }
        }
    }

    /** Solo estos roles (vía permiso) pueden editar/override el Total Mora. */
    public function canEditMora(): bool
    {
        return auth()->user()?->can('pagos.mora-manual') ?? false;
    }

    /* ═══ Modal "Pagar por cuotas" ═══
       Lista las cuotas pendientes con su saldo, días de atraso y mora
       individual (días calendario × tarifa de la cuota). El cajero SELECCIONA
       qué cuotas va a pagar: la suma de sus saldos arma el Monto a Pagar, y
       la mora por fila (editable con pagos.mora-manual) suma al Total Mora
       por el MISMO circuito del override gerencial — si difiere de la
       calculada exige motivo y deja rastro en mora_overrides.

       La selección es PREFIJO estricto (marcar una cuota marca todas las
       anteriores; desmarcarla desmarca las posteriores): el motor de pagos
       imputa FIFO a la cuota más antigua primero, así que "saltarse" una
       cuota es imposible — el preview debe ser el cobro real.

       Ojo: la mora CALCULADA del cobro corre solo desde la cuota vencida
       más antigua (homólogo legacy); el desglose del modal acumula cada
       cuota vencida por separado, así que su total puede ser mayor. */

    /** @var array<int, array{num:int, venc:string, saldo:float, dias:int, rate:float, calc:float, valor:string, sel:bool}> */
    public array $moraCuotas = [];

    /**
     * Cuotas cuya mora compone el Total Mora tras "elegir cuotas" (17/10,
     * Antony): el rótulo de la banda de Atraso las nombra ("cuotas 1 a 3").
     * Vacío = el Total Mora es la calculada global, de la impaga más antigua.
     * Se limpia cuando el cajero vuelve a teclear el Monto a Pagar.
     *
     * @var list<int>
     */
    public array $moraCuotasAplicadas = [];

    public function abrirMoraCuotas(): void
    {
        $this->moraCuotas = [];
        if (! $this->credit) {
            return;
        }

        $hoy = now()->startOfDay();
        $pendientes = DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('pagado', 0)->where('importe_cuota', '>', 0)
            ->orderBy('fecha_vencimiento')
            ->get(['num_cuota', 'fecha_vencimiento', 'importe_cuota', 'importe_interes', 'importe_excedente',
                'importe_aplicado', 'interes_aplicado', 'excedente_aplicado']);

        foreach ($pendientes as $ins) {
            $venc = Carbon::parse($ins->fecha_vencimiento)->startOfDay();
            $dias = max(0, (int) floor($venc->diffInDays($hoy, false)));
            $cuotaTotal = (float) $ins->importe_cuota + (float) $ins->importe_interes + (float) $ins->importe_excedente;
            $saldo = round($cuotaTotal - (float) $ins->importe_aplicado - (float) $ins->interes_aplicado - (float) $ins->excedente_aplicado, 2);
            $rate = $this->credit->moraDiaria($cuotaTotal);
            $calc = round($dias * $rate, 2);
            $this->moraCuotas[] = [
                'num' => (int) $ins->num_cuota,
                'venc' => $venc->format('Y-m-d'),
                'saldo' => $saldo,
                'dias' => $dias,
                'rate' => $rate,
                'calc' => $calc,
                'valor' => number_format($calc, 2, '.', ''),
                'sel' => $dias > 0, // preselección: lo vencido (siempre es el prefijo más antiguo)
            ];
        }

        $this->dispatch('mora-cuotas-open');
    }

    /** Marca/desmarca manteniendo el prefijo FIFO (sin huecos en la selección). */
    public function toggleCuota(int $i): void
    {
        if (! isset($this->moraCuotas[$i])) {
            return;
        }

        $this->imponerPrefijo($i, ! $this->moraCuotas[$i]['sel']);
    }

    /**
     * Hook de wire:model del checkbox: cualquier cambio de `sel` pasa por la
     * regla del prefijo, así que un checkbox marcado "a la mala" (o un update
     * manipulado) se corrige en el servidor y el morph lo revierte en el DOM.
     */
    public function updatedMoraCuotas($value, string $key): void
    {
        if (! str_ends_with($key, '.sel')) {
            return;
        }

        $i = (int) explode('.', $key)[0];
        if (isset($this->moraCuotas[$i])) {
            $this->imponerPrefijo($i, (bool) $this->moraCuotas[$i]['sel']);
        }
    }

    private function imponerPrefijo(int $i, bool $marcar): void
    {
        foreach ($this->moraCuotas as $j => $fila) {
            if ($marcar && $j <= $i) {
                $this->moraCuotas[$j]['sel'] = true;
            } elseif (! $marcar && $j >= $i) {
                $this->moraCuotas[$j]['sel'] = false;
            }
        }
    }

    /**
     * Selección → cobro: Monto a Pagar = suma de saldos de las cuotas
     * marcadas; Total Mora = suma de sus moras editadas (solo con permiso;
     * sin él, la mora del cobro sigue siendo la calculada global).
     */
    public function aplicarCuotas(): void
    {
        $this->salirDeCancelacionHasta();
        $monto = 0.0;
        $mora = 0.0;
        $haySeleccion = false;
        $conMora = [];
        foreach ($this->moraCuotas as $fila) {
            if (! $fila['sel']) {
                break; // prefijo estricto: en la primera desmarcada se corta (el motor FIFO no salta cuotas)
            }
            $haySeleccion = true;
            $monto += (float) $fila['saldo'];
            if (is_numeric($fila['valor'] ?? null) && (float) $fila['valor'] > 0) {
                $mora += (float) $fila['valor'];
                $conMora[] = (int) $fila['num'];
            }
        }

        $this->monto = $haySeleccion ? number_format(round($monto, 2), 2, '.', '') : null;
        $this->montoTecleado = null;   // el monto de las cuotas elegidas manda
        $this->moraCuotasAplicadas = [];
        if ($this->canEditMora()) {
            $this->moraManual = $haySeleccion ? number_format(round($mora, 2), 2, '.', '') : null;
            // El Total Mora pasa a ser la suma del desglose: la banda nombra esas cuotas.
            $this->moraCuotasAplicadas = $haySeleccion ? $conMora : [];
            $this->motivoSegunDireccion();
        }
        $this->refrescarPreview();
        $this->dispatch('mora-cuotas-close');
    }

    /* ═══ Cobrar la mora acumulada (13/11, Antony, crédito 29440) ═══
       La mora de las cuotas YA PAGADAS con atraso sin cobrarla (con "Reserva Mora",
       por ejemplo: MoraExonerada) solo se cobraba al cancelar el crédito. Ahora
       cualquiera que cobra la cobra con el crédito vigente, eligiendo las cuotas. Se
       anota en la propia cuota (importe_mora + fila 'MA' del cobro), así deja de salir
       como exonerada en el cronograma y al cancelar ya no se vuelve a cobrar.
       13/11 (Antony, mismo día): el importe de cada cuota es editable, hasta lo que la
       cuota debe redondeado hacia arriba a 0.10 ("si tiene 9.52, hasta 9.60, más de eso
       no"). Cobrar menos no perdona nada: el resto sigue como mora acumulada (se cobra
       otro día o se exonera al cancelar, con su motivo). */

    /** @var list<array{num: int, dias: int, monto: float, tope: float, valor: string, sel: bool}> filas del modal */
    public array $moraAcumFilas = [];

    /** Lo más que se cobra de la mora acumulada de una cuota: lo que debe, redondeado hacia arriba a 0.10. */
    public static function topeMoraAcumulada(float $debe): float
    {
        $centavos = (int) round($debe * 100);

        return intdiv($centavos + 9, 10) * 10 / 100;
    }

    /**
     * Mora acumulada que entra en ESTE cobro: número de cuota => importe a cobrar. Solo
     * la fijan los métodos del servidor, y al cobrar se vuelve a comparar con lo que
     * cada cuota debe (moraAcumuladaElegida).
     *
     * @var array<int, float>
     */
    #[Locked]
    public array $moraAcumCuotas = [];

    public function abrirMoraAcumulada(): void
    {
        $this->moraAcumFilas = [];
        $this->resetErrorBag();
        if (! $this->credit || $this->cancel) {
            return;
        }

        foreach (MoraExonerada::porCuota($this->credit) as $num => $m) {
            // La primera vez van todas marcadas y completas; al volver a abrir, lo que ya se eligió.
            $elegido = $this->moraAcumCuotas[(int) $num] ?? null;
            $this->moraAcumFilas[] = [
                'num' => (int) $num,
                'dias' => (int) $m['dias'],
                'monto' => (float) $m['monto'],
                'tope' => self::topeMoraAcumulada((float) $m['monto']),
                'valor' => number_format($elegido ?? (float) $m['monto'], 2, '.', ''),
                'sel' => $this->moraAcumCuotas === [] || $elegido !== null,
            ];
        }

        $this->dispatch('mora-acum-open');
    }

    public function aplicarMoraAcumulada(): void
    {
        $this->resetErrorBag();
        // Lo que cada cuota debe sale del servidor: el "monto" de la fila viene del navegador.
        $debe = $this->credit ? MoraExonerada::porCuota($this->credit) : [];

        $elegidas = [];
        foreach ($this->moraAcumFilas as $i => $fila) {
            if (! $fila['sel']) {
                continue;
            }
            $num = (int) $fila['num'];
            $debeCuota = round((float) ($debe[$num]['monto'] ?? 0), 2);
            $tope = self::topeMoraAcumulada($debeCuota);
            $valor = is_numeric($fila['valor'] ?? null) ? round((float) $fila['valor'], 2) : 0.0;
            if ($valor < 0.01) {
                $this->addError("moraAcumFilas.{$i}.valor", "Cuota {$num}: escribe un importe mayor que 0 o desmárcala.");
            } elseif ($valor > $tope + 0.001) {
                $this->addError("moraAcumFilas.{$i}.valor", "Cuota {$num}: su mora acumulada es S/ ".number_format($debeCuota, 2)
                    .($tope > $debeCuota + 0.001 ? ', se puede cobrar hasta S/ '.number_format($tope, 2).' con el redondeo.' : ', no se puede cobrar más.'));
            } else {
                $elegidas[$num] = $valor;
            }
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        ksort($elegidas);
        $this->moraAcumCuotas = $elegidas;
        $this->refrescarPreview();
        $this->dispatch('mora-acum-close');
    }

    public function quitarMoraAcumulada(): void
    {
        $this->moraAcumCuotas = [];
        $this->refrescarPreview();
    }

    /**
     * La mora acumulada que se cobra en este cobro, comparada en el servidor con lo que
     * cada cuota debe HOY (MoraExonerada). Una cuota que ya no debe lo elegido (otra caja
     * cobró antes) queda fuera, y validarCobro lo avisa. Al cancelar no aplica: la
     * cancelación ya cobra (o exonera) TODA la acumulada.
     *
     * @return list<array{num: int, id: int, dias: int, monto: float, debe: float}>
     */
    private function moraAcumuladaElegida(): array
    {
        if (! $this->credit || $this->cancel || $this->moraAcumCuotas === []) {
            return [];
        }

        $pendiente = MoraExonerada::porCuota($this->credit);
        $ids = DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->whereIn('num_cuota', array_keys($this->moraAcumCuotas))
            ->pluck('id', 'num_cuota');

        $elegida = [];
        foreach ($this->moraAcumCuotas as $num => $monto) {
            $debe = round((float) ($pendiente[$num]['monto'] ?? 0), 2);
            $monto = round((float) $monto, 2);
            if (isset($ids[$num]) && $monto >= 0.01 && $monto <= self::topeMoraAcumulada($debe) + 0.001) {
                $elegida[] = ['num' => (int) $num, 'id' => (int) $ids[$num], 'dias' => (int) $pendiente[$num]['dias'], 'monto' => $monto, 'debe' => $debe];
            }
        }
        usort($elegida, fn ($a, $b) => $a['num'] <=> $b['num']);

        return $elegida;
    }

    /**
     * ¿Este cobro es SOLO de mora acumulada? (20/11, Antony, 29404: "si quiero pagar solo la
     * mora acumulada de la cuota 1, me obliga a pagar la mora de la cuota 2"). Sin Monto a
     * Pagar no se paga ninguna cuota, así que la mora vigente de la impaga más antigua no
     * entra en el cobro ni se reserva: sigue corriendo con su cuota y se cobra al pagarla.
     */
    private function soloMoraAcumulada(): bool
    {
        return ! $this->cancel && $this->moraAcumCuotas !== [] && (float) $this->monto < 0.005;
    }

    /**
     * Abre "Calcular cancelación": entrega al modal (Alpine) los datos de la
     * fórmula, así el total se recalcula en el navegador mientras el cajero
     * elige la cuota, sin ir al servidor en cada cambio.
     *
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function abrirCancelacion(): ?array
    {
        if (! $this->credit || $this->credit->situacion !== 'Activo') {
            return null;
        }

        $plan = $this->planCancelacion();
        if ($plan === null) {
            $this->dispatch('errorAlert', ['message' => $this->motivoSinCalculoDeCancelacion()]);

            return null;
        }

        return $this->datosCancelacion($plan);
    }

    /**
     * Abre "Calcular pagos" (30/10, Antony: antes "Calcular cancelación"): la ventana con dos pestañas,
     * la cancelación (si el crédito la admite) y los pagos a una fecha, con los vencimientos del crédito
     * para pintarlos en el calendario.
     *
     * @return array{cancelacion: ?array, cancelacion_al_dia: ?array, mora_acumulada: ?array{debe: float, tope: float, rotulo: string, elegida: ?float}, mora_del_cobro: array{reservada: bool, elegida: ?float}, sin_cancelacion: ?string, vencimientos: list<array{num: int, fecha: string, pagada: bool}>, hoy: string, puede_mora: bool}|null
     */
    #[Renderless]
    public function abrirCalcularPagos(): ?array
    {
        if (! $this->credit || $this->credit->situacion !== 'Activo') {
            return null;
        }

        $plan = $this->planCancelacion();
        // 06/11 (28732): sin la fórmula por cuota (mensual de una cuota) la pestaña da lo de cancelar hoy.
        $alDia = $plan === null ? $this->cancelacionAlDia() : null;

        return [
            'cancelacion' => $plan !== null ? $this->datosCancelacion($plan) : null,
            'cancelacion_al_dia' => $alDia,
            // 20/11 (Antony, 29404): check "Agregar mora acumulada" de la pestaña, con el importe editable.
            'mora_acumulada' => $this->datosMoraAcumulada(),
            // 21/11 (Antony, 29036): casilla editable de la mora del cobro, al lado de la acumulada.
            'mora_del_cobro' => $this->datosMoraDelCobro(),
            'sin_cancelacion' => $plan === null && $alDia === null ? $this->motivoSinCalculoDeCancelacion() : null,
            'vencimientos' => PagosAUnaFecha::vencimientos($this->credit),
            'hoy' => now()->toDateString(),
            // Sin permiso de Total Mora, el cobro pone su mora calculada (la de la impaga más antigua).
            'puede_mora' => $this->canEditMora(),
        ];
    }

    /**
     * "Pagos a una fecha": lo que el cliente debe pagar si paga ese día (PagosAUnaFecha), con las
     * $cuantas cuotas marcadas desde la más antigua (null = todas).
     *
     * @return array<string, mixed>|null
     */
    #[Renderless]
    public function calcularPagosAl(string $fecha, ?int $cuantas = null): ?array
    {
        $dia = $this->fechaDeCalculo($fecha);

        return $this->credit && $dia ? PagosAUnaFecha::calcular($this->credit, $dia, $cuantas) : null;
    }

    /**
     * Lleva "Pagos a una fecha" al cobro por el mismo camino de "elegir cuotas": Monto a Pagar = saldos
     * de esas cuotas y, con permiso de Total Mora, la mora de cada una a la fecha elegida.
     */
    public function usarPagosAl(string $fecha, ?int $cuantas = null): bool
    {
        $dia = $this->fechaDeCalculo($fecha);
        if (! $this->credit || $this->credit->situacion !== 'Activo' || ! $dia) {
            return false;
        }

        $calculo = PagosAUnaFecha::calcular($this->credit, $dia, $cuantas);
        $elegidas = array_values(array_filter($calculo['filas'], fn (array $f) => $f['sel']));
        if ($elegidas === []) {
            $this->dispatch('errorAlert', ['message' => $calculo['filas'] === []
                ? "Al {$calculo['fecha']} no hay cuotas por pagar."
                : 'Marca al menos una cuota.']);

            return false;
        }

        $this->moraCuotas = array_map(fn (array $f) => [
            'num' => $f['num'], 'venc' => $f['venc'], 'saldo' => $f['saldo'], 'dias' => $f['dias'],
            'rate' => $f['tarifa'], 'calc' => $f['mora'], 'valor' => number_format($f['mora'], 2, '.', ''), 'sel' => true,
        ], $elegidas);
        $this->aplicarCuotas();
        $this->dispatch('monto-usado');

        return true;
    }

    private function fechaDeCalculo(string $fecha): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('!Y-m-d', $fecha);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Lo que la pestaña de cancelación necesita para recalcular en el navegador.
     *
     * @param  array<string, mixed>  $plan  CancelacionHastaCuota::plan()
     * @return array<string, mixed>
     */
    private function datosCancelacion(array $plan): array
    {
        $sugerida = $this->cancelHasta ?? $plan['vencidas'];
        $moraVencidas = $this->moraPorCuotasVencidas(now());

        return $plan + [
            'credito' => (int) $this->credit->id,
            'sugerida' => max($plan['minimo'], min($plan['maximo'], $sugerida)),
            // Solo para informar: la mora la cobra el cobro como siempre (06/11). Con el cálculo es la suma
            // de la de cada cuota vencida (30/10), porque el monto las paga todas.
            'mora' => $moraVencidas['monto'],
            'mora_rotulo' => RotuloCuotas::de($moraVencidas['cuotas']),
        ];
    }

    /**
     * Lleva el total de la pestaña "Cancelación" al Monto a Pagar. El monto lo calcula el servidor; del
     * navegador solo llega la cuota elegida.
     *
     * 06/11/2026 (Antony, crédito 28732): "no debería cancelar el crédito, debería quedar aún como
     * pendiente; ellos luego tienen otro proceso de cancelación, esto solo serviría para cancelar el
     * monto". Ya no enciende Cancelado ni toca la mora: el cobro es un pago normal (la mora, como en
     * cualquier cobro) y el crédito queda Activo. Antes encendía Cancelado y exoneraba la mora y el
     * interés de las cuotas siguientes. Cancelar con la fórmula sigue posible solo encendiendo a mano
     * el switch "Cancelado".
     *
     * 20/11/2026 (Antony, 29404): $moraAcumulada es el importe del check "Agregar mora acumulada"
     * (null = sin marcar). Queda elegida para el cobro como con "Cobrar mora acumulada".
     *
     * 21/11/2026 (Antony, 29036): $cobrarMora y $mora son la casilla editable de la mora del cobro
     * (elegirMoraDelCalculo); sin ellos, el cálculo no toca la mora ni "Reserva Mora".
     */
    public function aplicarCancelacion(int $hasta, ?float $moraAcumulada = null, ?bool $cobrarMora = null, ?float $mora = null): bool
    {
        if (! $this->credit || $this->credit->situacion !== 'Activo') {
            return false;
        }

        $plan = $this->planCancelacion();
        if ($plan === null) {
            $this->dispatch('errorAlert', ['message' => $this->motivoSinCalculoDeCancelacion()]);

            return false;
        }

        if ($hasta < $plan['minimo'] || $hasta > $plan['maximo']) {
            $this->dispatch('errorAlert', ['message' => "Elige una cuota entre la {$plan['minimo']} y la {$plan['maximo']}."]);

            return false;
        }

        if (! $this->moraDelCalculoVale($cobrarMora, $mora) || ! $this->elegirMoraAcumuladaDelCalculo($moraAcumulada)) {
            return false;
        }

        $this->monto = number_format(CancelacionHastaCuota::monto($plan, $hasta), 2, '.', '');
        $this->updatedMonto();      // lo mismo que al teclear un monto (también sale de un cálculo anterior)
        $this->cancelHasta = $hasta;
        $this->cancelUltimaCuota = false;
        $this->cancel = false;
        // El crédito queda vigente: el cobro no pregunta si se cancela (confirmarPago).
        $this->decisionTotal = 'no';
        // Con el cálculo la mora es la suma de cada cuota vencida (moraCalcAt): el Total Mora
        // que updatedMonto() precargó (solo la más antigua) no debe mandar sobre ella.
        $this->moraManual = null;
        $this->elegirMoraDelCalculo($cobrarMora, $mora);
        $this->dispatch('monto-usado');

        return true;
    }

    /**
     * Lo de cancelar hoy en un crédito sin la fórmula por cuota (mensual de una cuota): capital
     * pendiente + interés a la fecha, la misma cifra que habilita el switch Cancelado. La mora es la
     * que el cobro cobraría, solo para informar. Null si no queda nada por cancelar.
     *
     * @return array{capital: float, interes: float, total: float, mora: float}|null
     */
    private function cancelacionAlDia(): ?array
    {
        $d = $this->deudaCalcs();
        $interes = round((float) $d['int_cancelar'] + (float) $d['exc_hoy'], 2);
        $total = round((float) $d['cap_pendiente_total'] + $interes, 2);
        if ($total <= 0.01) {
            return null;
        }

        return [
            'capital' => round((float) $d['cap_pendiente_total'], 2),
            'interes' => $interes,
            'total' => $total,
            'mora' => round((float) $this->buildCalcs()['total_mora_calc'], 2),
        ];
    }

    /**
     * Pestaña "Cancelación" de un crédito sin la fórmula por cuota (06/11, Antony, crédito 28732): lleva
     * lo de cancelar hoy al Monto a Pagar sin encender Cancelado. El crédito queda vigente.
     */
    public function aplicarMontoDeCancelacion(?float $moraAcumulada = null, ?bool $cobrarMora = null, ?float $mora = null): bool
    {
        if (! $this->credit || $this->credit->situacion !== 'Activo' || $this->planCancelacion() !== null) {
            return false;
        }

        $datos = $this->cancelacionAlDia();
        if ($datos === null) {
            $this->dispatch('errorAlert', ['message' => 'Este crédito no tiene saldo por cancelar.']);

            return false;
        }

        if (! $this->moraDelCalculoVale($cobrarMora, $mora) || ! $this->elegirMoraAcumuladaDelCalculo($moraAcumulada)) {
            return false;
        }

        $this->monto = number_format($datos['total'], 2, '.', '');
        $this->updatedMonto();      // lo mismo que al teclear un monto
        $this->montoDeCancelacion = true;
        $this->cancelUltimaCuota = false;
        $this->cancel = false;
        $this->decisionTotal = 'no';
        $this->elegirMoraDelCalculo($cobrarMora, $mora);
        $this->dispatch('monto-usado');

        return true;
    }

    /**
     * Casilla editable de la mora del cobro en la pestaña "Cancelación" (21/11/2026, Antony, crédito
     * 29036: "hay un check para la mora acumulada pero también hay que colocar un check editable en Mora
     * (cuotas 16 a 31)"). No trae reglas nuevas: son dos atajos a lo que la pantalla ya tenía.
     *  · Sin marcar = "Reserva Mora": el cobro no lleva esa mora y queda como mora acumulada.
     *  · Con otro importe = el Total Mora editable, solo con el permiso de mora manual; como siempre,
     *    el cambio pide su motivo y deja rastro (mora_overrides).
     * Aquí va el estado con el que abre la casilla: si la mora está reservada y, dentro de un cálculo
     * ya aplicado, el importe que se tecleó.
     *
     * @return array{reservada: bool, elegida: ?float}
     */
    private function datosMoraDelCobro(): array
    {
        $enCalculo = $this->cancelHasta !== null || $this->montoDeCancelacion;

        return [
            'reservada' => $this->ckmora,
            'elegida' => $enCalculo && $this->canEditMora() && is_numeric($this->moraManual) ? round((float) $this->moraManual, 2) : null,
        ];
    }

    /** Falso, con su aviso, si la casilla de la mora del cobro llega marcada con un importe que no vale; entonces no cambia nada. */
    private function moraDelCalculoVale(?bool $cobrar, ?float $importe): bool
    {
        if ($cobrar !== false && $importe !== null && $this->canEditMora() && round($importe, 2) < 0.01) {
            $this->dispatch('errorAlert', ['message' => 'Escribe un importe de mora mayor que 0 o desmarca la casilla.']);

            return false;
        }

        return true;
    }

    /**
     * Deja en el cobro lo elegido en la casilla de la mora (datosMoraDelCobro). Se llama con el cálculo
     * ya puesto, porque la mora calculada depende de él. $cobrar null = la casilla no vino: "Reserva Mora"
     * queda como esté. Sin permiso de mora manual el importe no cuenta: el cobro lleva la calculada.
     */
    private function elegirMoraDelCalculo(?bool $cobrar, ?float $importe): void
    {
        if ($cobrar !== null) {
            $this->ckmora = ! $cobrar;
        }
        if ($this->ckmora || $importe === null || ! $this->canEditMora()) {
            return;
        }

        $importe = round($importe, 2);
        $calculada = round((float) $this->buildCalcs()['total_mora_calc'], 2);
        if (abs($importe - $calculada) >= 0.005) {
            $this->moraManual = number_format($importe, 2, '.', '');
        } elseif ($this->moraManual !== null && $this->moraManual !== '') {
            $this->moraManual = number_format($calculada, 2, '.', '');
        }
        $this->motivoSegunDireccion();
    }

    /**
     * Mora acumulada para el check de la pestaña "Cancelación" (20/11/2026, Antony, crédito 29404:
     * "un check para agregarle la suma de la mora acumulada, con la opción de poder editarla"): lo
     * que se debe, hasta cuánto se puede cobrar (cada cuota hasta su redondeo a 0.10, como en
     * "Cobrar mora acumulada"), de qué cuotas es y lo ya elegido para este cobro. Null si no hay.
     *
     * @return array{debe: float, tope: float, rotulo: string, elegida: ?float}|null
     */
    private function datosMoraAcumulada(): ?array
    {
        $porCuota = $this->credit ? MoraExonerada::porCuota($this->credit) : [];
        $debe = round(array_sum(array_column($porCuota, 'monto')), 2);
        if ($debe < 0.01) {
            return null;
        }

        return [
            'debe' => $debe,
            'tope' => round(array_sum(array_map(fn (array $m) => self::topeMoraAcumulada((float) $m['monto']), $porCuota)), 2),
            'rotulo' => RotuloCuotas::de(array_keys($porCuota)),
            'elegida' => $this->moraAcumCuotas !== [] ? round(array_sum($this->moraAcumCuotas), 2) : null,
        ];
    }

    /**
     * Deja elegida para el cobro la mora acumulada marcada en la pestaña "Cancelación": null (check
     * sin marcar) no cobra ninguna; un importe se reparte entre las cuotas que la deben. Falso, con
     * su aviso, si el importe no vale; entonces no cambia nada.
     */
    private function elegirMoraAcumuladaDelCalculo(?float $importe): bool
    {
        if ($importe === null) {
            $this->moraAcumCuotas = [];

            return true;
        }

        $datos = $this->datosMoraAcumulada();
        if ($datos === null) {
            $this->dispatch('errorAlert', ['message' => 'Este crédito ya no tiene mora acumulada por cobrar.']);

            return false;
        }

        $importe = round($importe, 2);
        if ($importe < 0.01) {
            $this->dispatch('errorAlert', ['message' => 'Escribe un importe de mora acumulada mayor que 0 o desmarca la casilla.']);

            return false;
        }

        $reparto = $this->repartirMoraAcumulada($importe);
        if ($reparto === null) {
            $this->dispatch('errorAlert', ['message' => 'La mora acumulada es S/ '.number_format($datos['debe'], 2)
                .($datos['tope'] > $datos['debe'] + 0.001 ? ': se puede cobrar hasta S/ '.number_format($datos['tope'], 2).' con el redondeo.' : ': no se puede cobrar más.')]);

            return false;
        }

        $this->moraAcumCuotas = $reparto;

        return true;
    }

    /**
     * Reparte un importe de mora acumulada entre las cuotas que la deben, desde la más antigua:
     * primero lo que debe cada una y, si aún sobra, su redondeo a 0.10. Lo que no alcanza a cubrir
     * sigue como mora acumulada (no se perdona). Null si el importe pasa de lo que se puede cobrar.
     *
     * @return array<int, float>|null número de cuota => importe
     */
    private function repartirMoraAcumulada(float $importe): ?array
    {
        $porCuota = MoraExonerada::porCuota($this->credit);
        ksort($porCuota);

        // En céntimos: sumar y restar decimales de coma flotante dejaba restos de 0.0000001.
        $resto = (int) round($importe * 100);
        $reparto = [];
        foreach ($porCuota as $num => $m) {
            $toma = min($resto, (int) round((float) $m['monto'] * 100));
            if ($toma > 0) {
                $reparto[(int) $num] = $toma;
                $resto -= $toma;
            }
        }
        foreach ($porCuota as $num => $m) {
            $redondeo = (int) round(self::topeMoraAcumulada((float) $m['monto']) * 100) - (int) round((float) $m['monto'] * 100);
            $toma = min($resto, $redondeo);
            if ($toma > 0) {
                $reparto[(int) $num] = ($reparto[(int) $num] ?? 0) + $toma;
                $resto -= $toma;
            }
        }
        if ($resto > 0) {
            return null;
        }

        return array_map(fn (int $centimos) => $centimos / 100, $reparto);
    }

    /** El monto viene de la pestaña "Cancelación" y el crédito queda vigente (06/11). */
    private function esSoloMontoDelCalculo(): bool
    {
        return ($this->cancelHasta !== null || $this->montoDeCancelacion) && ! $this->cancel;
    }

    /**
     * La cuenta de "Calcular cancelación" para el aviso del recibo, o null sin cálculo.
     *
     * @return array{cuota: int, interes_cuota: float, interes: float, capital: float, pagado: float, total: float, ultima: int, exonerado: float}|null
     */
    private function cuentaCancelacionHasta(): ?array
    {
        $plan = $this->cancelHasta !== null ? $this->planCancelacion() : null;
        if ($plan === null) {
            return null;
        }

        $cuota = max($plan['minimo'], min($plan['maximo'], $this->cancelHasta));
        $total = CancelacionHastaCuota::monto($plan, $cuota);

        return [
            'cuota' => $cuota,
            'interes_cuota' => $plan['interes_cuota'],
            'interes' => round($plan['interes_cuota'] * $cuota, 2),
            'capital' => $plan['capital'],
            'pagado' => $plan['pagado'],
            'total' => $total,
            'ultima' => $plan['ultima_cuota'],
            // Lo que condonarInteresFuturo() le quitará al interés de las cuotas siguientes.
            'exonerado' => round(max(0.0, $plan['saldo_al_cancelar'] - $total), 2),
        ];
    }

    private function motivoSinCalculoDeCancelacion(): string
    {
        return CancelacionHastaCuota::aplica($this->credit)
            ? 'Este crédito no tiene interés por cuota pendiente para calcular la cancelación.'
            : 'En los créditos mensuales de una cuota el interés corre por mes: usa el switch Cancelado.';
    }

    /** Plan de "Calcular cancelación" del crédito, una vez por petición. */
    private function planCancelacion(): ?array
    {
        if ($this->planCancelacionCache === false) {
            $this->planCancelacionCache = $this->credit
                ? CancelacionHastaCuota::plan($this->credit, Carbon::parse($this->fecpag))
                : null;
        }

        return $this->planCancelacionCache;
    }

    /**
     * Otro monto (tecleado o de "elegir cuotas") deja sin efecto la
     * cancelación calculada, y apaga Cancelado porque la encendió ella.
     */
    private function salirDeCancelacionHasta(): void
    {
        if ($this->cancelHasta === null && ! $this->montoDeCancelacion) {
            return;
        }

        $this->cancelHasta = null;
        $this->montoDeCancelacion = false;
        $this->cancel = false;
        $this->decisionTotal = '';
        // Los switches de exoneración los fijó el cálculo: vuelven a su valor normal.
        $this->quitarMora = false;
        $this->quitarMoraAcum = false;
    }

    /**
     * Al escribir el Monto a Pagar (>0) se desbloquea el Total Mora para los
     * roles autorizados, precargado con la mora calculada para que puedan
     * ajustarlo. Si el monto vuelve a 0/vacío, se rebloquea y vuelve al cálculo.
     */
    /** Quitar mora manda sobre el campo Total Mora: al encenderlo, el override se limpia. */
    public function updatedQuitarMora($value): void
    {
        if ($value) {
            $this->moraManual = null;
            $this->moraMotivo = 'Mora exonerada';
        }
        $this->refrescarPreview();
    }

    public function updatedQuitarMoraAcum(): void
    {
        $this->refrescarPreview();
    }

    public function updatedCondonarMotivo(): void
    {
        $this->refrescarPreview();
    }

    /** Si el ticket del modal ya está armado, cualquier cambio de switches lo reconstruye. */
    private function refrescarPreview(): void
    {
        if ($this->preview) {
            $this->preview = $this->construirPreview();
        }
    }

    /**
     * El motivo pre-escrito "Mora exonerada" solo tiene sentido cuando la
     * mora BAJA (la rebaja rutinaria). Si el override la SUBE (p. ej. el
     * desglose por cuota del modal), el motivo queda EN BLANCO para que el
     * responsable lo explique con sus palabras (04/09, pedido de Antony).
     * Nunca pisa un motivo ya tipeado por el usuario.
     */
    private function motivoSegunDireccion(): void
    {
        $c = $this->buildCalcs();
        if (($c['mora_ajustada'] ?? false) && $c['mora_ajuste_diff'] > 0) {
            if ($this->moraMotivo === 'Mora exonerada') {
                $this->moraMotivo = '';
            }
        } elseif (blank($this->moraMotivo)) {
            $this->moraMotivo = 'Mora exonerada';
        }
    }

    public function updatedMoraManual(): void
    {
        $this->motivoSegunDireccion();
        $this->refrescarPreview();
    }

    public function updatedMonto(): void
    {
        // El cajero volvió a teclear: lo guardado para el modo estricto caduca,
        // y el Total Mora deja de corresponder a las cuotas elegidas.
        $this->salirDeCancelacionHasta();
        $this->montoTecleado = null;
        $this->moraCuotasAplicadas = [];

        if (! $this->canEditMora()) {
            return;
        }

        if ((float) $this->monto > 0) {
            if ($this->moraManual === null || $this->moraManual === '') {
                $this->moraManual = $this->buildCalcs()['total_mora_calc'];
            }
        } else {
            $this->moraManual = null;
            $this->moraMotivo = 'Mora exonerada';
        }
    }

    private function buildCalcs(): array
    {
        if (! $this->credit) {
            return $this->emptyCalcs();
        }

        $importe = (float) $this->credit->importe;
        $interesPct = (float) $this->credit->interes;
        $interes = round($importe * $interesPct / 100, 2);
        $totalCredito = $importe + $interes;

        $totals = DB::table('credit_installments')->where('credit_id', $this->credit->id)
            ->selectRaw('SUM(importe_cuota) as cuota, SUM(importe_interes) as interes, SUM(importe_excedente) as exc,
                         SUM(importe_aplicado) as apli, SUM(interes_aplicado) as iapli, SUM(excedente_aplicado) as eapli,
                         SUM(importe_mora) as mora')->first();

        $saldoPendiente = (float) $totals->cuota + (float) $totals->interes + (float) $totals->exc
            - (float) $totals->apli - (float) $totals->iapli - (float) $totals->eapli;

        $moraInfo = $this->moraCalcAt(now());
        $minFechaStr = $moraInfo['fecha_venc'];
        $diasddd = $moraInfo['dias_atraso'];
        $diasFinal = $moraInfo['dias_final'];
        $moraRate = $moraInfo['mora_rate'];
        $totMoraCalc = $moraInfo['mora_calc'];

        // Override de Total Mora: solo si el usuario tiene permiso y escribió un
        // valor numérico válido. El gate de permiso vive aquí (servidor), así que
        // un usuario sin permiso no puede inyectar mora manipulando el front.
        $usaManual = $this->canEditMora()
            && $this->moraManual !== null && $this->moraManual !== ''
            && is_numeric($this->moraManual);
        $totMora = $usaManual ? round((float) $this->moraManual, 2) : $totMoraCalc;

        $moraAcumulada = (float) DB::table('mora_acumulada')->where('credit_id', $this->credit->id)->sum('importe');

        // Homologado al legacy calimp(): al escribir el Monto a Pagar, el Saldo
        // Pendiente mostrado refleja lo que quedaría DESPUÉS del pago
        // (saldo - monto), y el Saldo P.+Mora usa ese restante. saldo_pendiente
        // (completo) se conserva aparte para validación y la lógica de Cancelado.
        $montoNum = (float) $this->monto;
        $saldoRestante = round($saldoPendiente - $montoNum, 2);

        return [
            'importe' => $importe, 'interes_pct' => $interesPct, 'interes_total' => $interes, 'total_credito' => $totalCredito,
            'saldo_pendiente' => round($saldoPendiente, 2), 'fecha_venc' => $minFechaStr,
            'saldo_restante' => $saldoRestante,
            'dias_atraso' => $diasddd, 'dias_final' => $diasFinal,
            'mora_rate' => $moraRate, 'total_mora' => $totMora, 'total_mora_calc' => $totMoraCalc,
            'mora_cuota' => $moraInfo['cuota_num'],
            'mora_cuotas' => $usaManual ? $this->moraCuotasAplicadas : $moraInfo['cuotas'],
            'mora_manual' => $usaManual, 'mora_acumulada' => $moraAcumulada,
            // Ajuste REAL: el override cambió el monto. El campo viene precargado
            // con la mora calculada, así que "manual" sin cambio no es un ajuste
            // y no exige motivo.
            'mora_ajustada' => $usaManual && abs($totMora - $totMoraCalc) > 0.005,
            'mora_ajuste_diff' => round($totMora - $totMoraCalc, 2),
            'saldo_mora' => round($saldoPendiente + $totMora, 2),
            'saldo_mora_restante' => round($saldoRestante + $totMora, 2),
            'asesor_nombre' => $this->credit->client?->asesor?->name,
        ];
    }

    /**
     * Mora calculada a una fecha dada: días CALENDARIO corridos desde el
     * vencimiento impago más antiguo hasta $al × mora diaria, para todos los
     * tipos (02/09: semanal y diario dejaron de saltar sáb/dom — regla única
     * igual que mensual, decisión de Antony). Mora diaria = 5% de la cuota
     * vencida ÷7 (semanal) / ÷30 (mensual); los diarios mantienen su mora1
     * histórico. dias_atraso puede ser negativo si aún no vence (solo display;
     * la mora queda en 0 por el max). El descuento de días se eliminó
     * (2026-07-03); la única rebaja posible es el override gerencial de
     * Total Mora.
     */
    private function moraCalcAt(Carbon $al): array
    {
        $minIns = DB::table('credit_installments')->where('credit_id', $this->credit->id)
            ->where('pagado', 0)->where('importe_cuota', '>', 0)
            ->orderBy('fecha_vencimiento')
            ->first(['num_cuota', 'fecha_vencimiento', 'importe_cuota', 'importe_interes', 'importe_excedente']);
        $minFechaStr = $minIns?->fecha_vencimiento ? Carbon::parse($minIns->fecha_vencimiento)->format('Y-m-d') : null;

        $diasddd = 0;
        if ($minFechaStr) {
            $diasddd = (int) floor(Carbon::parse($minFechaStr)->diffInDays($al, false));
        }
        $diasFinal = max(0, (int) $diasddd);

        // La cuota real del cliente incluye el excedente de redondeo (cuota uniforme)
        $cuotaVencida = $minIns
            ? (float) $minIns->importe_cuota + (float) $minIns->importe_interes + (float) $minIns->importe_excedente
            : 0.0;
        $moraRate = $this->credit->moraDiaria($cuotaVencida);
        $moraCalc = round($diasFinal * $moraRate, 2);

        // 30/10 (Antony, 29427): con "Calcular cancelación" se pagan TODAS las cuotas vencidas, así que la
        // mora es la suma de la de cada una (como "elegir cuotas"), no solo la de la más antigua.
        $cuotasConMora = [];
        $diasTotal = $diasFinal;
        if ($this->cancelHasta !== null) {
            $porCuotas = $this->moraPorCuotasVencidas($al);
            $moraCalc = $porCuotas['monto'];
            $cuotasConMora = $porCuotas['cuotas'];
            $diasTotal = $porCuotas['dias'];
        }

        return [
            'fecha_venc' => $minFechaStr,
            // 17/10 (Antony): la pantalla dice de QUÉ cuota es esta mora — es la
            // de la impaga más antigua, no la suma de todas las vencidas.
            'cuota_num' => $minIns?->num_cuota !== null ? (int) $minIns->num_cuota : null,
            'dias_atraso' => $diasddd,
            'dias_final' => $diasFinal,
            'mora_rate' => $moraRate,
            'mora_calc' => $moraCalc,
            // Solo con el cálculo: las cuotas cuya mora se suma y sus días en total.
            'cuotas' => $cuotasConMora,
            'dias_total' => $diasTotal,
        ];
    }

    /**
     * Mora de cada cuota impaga vencida al $al (días calendario × tarifa de la cuota, igual que
     * "elegir cuotas"), sumada.
     *
     * @return array{monto: float, cuotas: list<int>, dias: int}
     */
    private function moraPorCuotasVencidas(Carbon $al): array
    {
        $dia = $al->copy()->startOfDay();
        $monto = 0.0;
        $cuotas = [];
        $diasTotal = 0;
        $pendientes = DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('pagado', 0)->where('importe_cuota', '>', 0)
            ->orderBy('fecha_vencimiento')
            ->get(['num_cuota', 'fecha_vencimiento', 'importe_cuota', 'importe_interes', 'importe_excedente']);

        foreach ($pendientes as $ins) {
            $dias = max(0, (int) floor(Carbon::parse($ins->fecha_vencimiento)->startOfDay()->diffInDays($dia, false)));
            if ($dias === 0) {
                continue;
            }
            $cuota = (float) $ins->importe_cuota + (float) $ins->importe_interes + (float) $ins->importe_excedente;
            $monto += round($dias * $this->credit->moraDiaria($cuota), 2);
            $cuotas[] = (int) $ins->num_cuota;
            $diasTotal += $dias;
        }

        return ['monto' => round($monto, 2), 'cuotas' => $cuotas, 'dias' => $diasTotal];
    }

    private function emptyCalcs(): array
    {
        return ['importe' => 0, 'interes_pct' => 0, 'interes_total' => 0, 'total_credito' => 0,
            'saldo_pendiente' => 0, 'fecha_venc' => null, 'saldo_restante' => 0, 'dias_atraso' => 0, 'dias_final' => 0,
            'mora_rate' => 0, 'total_mora' => 0, 'total_mora_calc' => 0, 'mora_cuota' => null, 'mora_cuotas' => [], 'mora_manual' => false,
            'mora_acumulada' => 0, 'saldo_mora' => 0, 'saldo_mora_restante' => 0, 'asesor_nombre' => null];
    }

    /**
     * Reglas de negocio del cobro. Devuelve el mensaje de error o null si el
     * pago puede registrarse. Se corre dos veces: al pedir la vista previa y
     * otra vez al confirmar, para que el modal no sea la única defensa.
     */
    private function validarCobro(): ?string
    {
        if (! $this->credit) {
            return 'No hay crédito seleccionado.';
        }

        // Solo créditos ACTIVOS admiten pagos (espejo del legacy, que aborta
        // con estado=0). El front oculta el formulario; esto respalda al UI
        // ante llamadas Livewire directas o estados desfasados en pantalla.
        if ($this->credit->situacion !== 'Activo') {
            return "El crédito está {$this->credit->situacion}: no admite pagos.";
        }

        // 22/10 (Antony): cada pago guarda desde dónde se cobra (latitud/longitud
        // del navegador de quien lo registra, como el legacy); el Map del reporte
        // la enlaza. Sin ubicación no se cobra (config prestamos.ubicacion_obligatoria).
        if (config('prestamos.ubicacion_obligatoria') && ! $this->tieneUbicacion()) {
            return 'Activa la ubicación del navegador para registrar el pago: el sistema guarda desde dónde se cobra.';
        }

        // 13/11 (Antony): "no me deja pagar si no pongo nada en monto a pagar". Para cobrar solo
        // la mora acumulada elegida, el Monto a Pagar vacío vale 0 (antes había que escribir el 0).
        if (($this->monto === null || trim((string) $this->monto) === '') && ! $this->cancel && $this->moraAcumCuotas !== []) {
            $this->monto = 0;
        }

        $this->validate([
            'monto' => 'required|numeric|min:0',
            'fecpag' => 'required|date',
            'moraManual' => 'nullable|numeric|min:0',
            'moraMotivo' => 'nullable|string|max:255',
        ]);

        // Ajustar la mora a mano exige explicar por qué: es dinero que se deja
        // de cobrar y hasta ahora no quedaba rastro de quién ni por qué.
        if ($this->buildCalcs()['mora_ajustada'] && mb_strlen(trim((string) $this->moraMotivo)) < 5) {
            return 'Indica el motivo del ajuste de la mora (mínimo 5 caracteres).';
        }

        // Exonerar también exige motivo: es dinero que se deja de cobrar,
        // misma regla que el ajuste. Solo si HAY mora que exonerar (>0):
        // con los switches encendidos por defecto, un crédito sin mora
        // se cancela sin pedir nada.
        if ($this->cancel) {
            $exoneraVigente = $this->quitarMora
                && (float) $this->buildCalcs()['total_mora_calc'] > 0.001;
            $exoneraAcum = $this->quitarMoraAcum
                && round(collect(MoraExonerada::porCuota($this->credit))->sum('monto'), 2) > 0.001;
            if (($exoneraVigente || $exoneraAcum)
                && mb_strlen(trim((string) $this->condonarMotivo)) < 5) {
                return 'Indica el motivo de la exoneración de mora (mínimo 5 caracteres).';
            }
        }

        // Método de pago: si es depósito, valida sus campos y el voucher.
        if ($this->metodoPago === 'deposito') {
            $this->validate([
                'depBanco' => 'required|string|in:'.implode(',', self::DEP_BANCOS),
                'depCuenta' => 'required|string|in:'.implode(',', self::DEP_CUENTAS),
                'depCanal' => 'required|string|in:'.implode(',', self::DEP_CANALES),
                'depFecha' => 'nullable|date',
                'voucherFoto' => 'nullable|image|max:10240',
            ], [
                'voucherFoto.image' => 'El voucher debe ser una imagen.',
                'voucherFoto.max' => 'La imagen del voucher debe pesar máximo 10 MB.',
            ]);
            if ($this->depCuenta === 'Otra' && trim($this->depCuentaOtra) === '') {
                return 'Indica el nombre de la cuenta receptora del depósito.';
            }
        }

        // Mapa 21/08: los cobros se registran SOLO con fecha del día (todos los roles).
        // 23/10: ya no hay cuadro de fecha; si la pantalla quedó abierta desde otro día, se recarga.
        if (Carbon::parse($this->fecpag)->format('Y-m-d') !== now()->format('Y-m-d')) {
            return 'Esta pantalla se abrió otro día: recárgala para cobrar con la fecha de hoy.';
        }

        if ($this->monto > $this->buildCalcs()['saldo_pendiente'] + 0.01) {
            return 'El monto excede el saldo pendiente.';
        }

        // Pantalla desfasada (otra caja ya la cobró): no se cobra a ciegas una mora que ya no se debe.
        if (! $this->cancel && $this->moraAcumCuotas !== []
            && count($this->moraAcumuladaElegida()) !== count($this->moraAcumCuotas)) {
            $this->moraAcumCuotas = [];

            return 'La mora acumulada elegida ya no está pendiente (¿se cobró en otra caja?). Revisa y vuelve a elegirla.';
        }

        // Gate servidor del switch Cancelado (espejo del disabled del front):
        // el monto debe cubrir al menos capital pendiente + interés a la fecha;
        // con "Interés completo" (30/09, pedido de Antony) el mínimo es el
        // cronograma entero.
        if ($this->cancel) {
            $necesario = $this->necesarioParaCancelar();
            if ($necesario - (float) $this->monto > 0.01) {
                if ($this->cancelHasta !== null) {
                    return 'Para cancelar con interés hasta la cuota '.$this->cancelHasta.' debes cubrir '.number_format($necesario, 2).'.';
                }

                return $this->cancelUltimaCuota
                    ? 'Con interés completo debes cubrir capital pendiente + interés de todo el cronograma ('.number_format($necesario, 2).').'
                    : 'Para cancelar debes cubrir capital pendiente + interés a la fecha ('.number_format($necesario, 2).').';
            }
        }

        return null;
    }

    /**
     * ¿El navegador entregó una ubicación válida? Coordenadas numéricas dentro
     * de rango y distintas de (0, 0), que es lo que manda un GPS apagado.
     */
    private function tieneUbicacion(): bool
    {
        $lat = $this->latitud;
        $lng = $this->longitud;
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            return false;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;

        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180
            && ! (abs($lat) < 0.000001 && abs($lng) < 0.000001);
    }

    /**
     * Botón "Pagar": no cobra todavía. Valida, arma la vista previa del
     * recibo y abre el modal donde el cajero confirma con "Cobrar" o
     * "Cobrar e imprimir".
     */
    public function confirmarPago(): void
    {
        // Modo estricto ANTES de validar: con el switch marcado el monto baja a
        // lo necesario, así un tecleado alto se AJUSTA en vez de rechazarse por
        // "excede el saldo". Sin switch NO se restaura nada: lo que el cajero ve
        // en el campo es lo que se cobra (restaurar aquí resucitaba un monto
        // viejo tras desmarcar el switch o tras elegir cuotas).
        if ($this->cancel) {
            $this->ajustarMontoAlCancelar();
        } else {
            $this->montoTecleado = null;
        }

        if ($error = $this->validarCobro()) {
            $this->dispatch('errorAlert', ['message' => $error]);

            return;
        }

        // Si el cajero ya marcó el switch, la decisión está tomada y no se le
        // vuelve a preguntar; si no, el modal exigirá que responda. Con el monto de la
        // pestaña "Cancelación" (06/11) el crédito queda vigente: no se pregunta.
        $this->decisionTotal = $this->cancel ? 'si' : ($this->esSoloMontoDelCalculo() ? 'no' : '');

        $this->preview = $this->construirPreview();
        $this->dispatch('ticket-confirm');
    }

    /**
     * ¿Este cobro liquida el crédito? Mismo umbral que habilita el switch:
     * capital pendiente + interés a la fecha (la mora va aparte).
     *
     * No depende de $cancel a propósito: la pregunta debe seguir visible en el
     * modal después de responderla.
     */
    public function cubreTotalidad(): bool
    {
        if (! $this->credit || ! is_numeric($this->monto)) {
            return false;
        }

        $cancelarHoy = $this->cancelHasta !== null
            ? $this->necesarioParaCancelar()
            : $this->deudaCalcs()['cancelar_cap_int'];

        return $cancelarHoy > 0.01 && ((float) $this->monto) - $cancelarHoy >= -0.01;
    }

    /** Al responder cambia el total (la mora acumulada entra o no), así que se rehace la vista previa. */
    public function updatedDecisionTotal(): void
    {
        if ($this->decisionTotal === 'si') {
            $this->cancel = true;
            $this->ajustarMontoAlCancelar();
            $this->subirMontoAInteresCompleto();
        } elseif ($this->decisionTotal === 'no') {
            // El cálculo de "Calcular cancelación" se conserva: con "No" el monto se cobra como un
            // pago normal (sin exonerar nada) y si vuelve a "Sí" sigue valiendo la fórmula.
            $this->cancel = false;
            $this->restaurarMontoTecleado();
        }

        if ($this->preview) {
            $this->preview = $this->construirPreview();
        }
    }

    /**
     * Modo estricto: si el monto supera lo necesario para cancelar hoy
     * (capital pendiente + interés a la fecha), se baja a esa cifra exacta.
     * Lo tecleado se conserva una sola vez (la primera) para el aviso y para
     * restaurarlo si el cajero cambia de idea. Un monto MENOR no se toca: lo
     * rechaza validarCobro().
     */
    private function ajustarMontoAlCancelar(): void
    {
        $necesario = $this->necesarioParaCancelar();
        if ($necesario <= 0.01 || ! is_numeric($this->monto)) {
            return;
        }

        if ((float) $this->monto - $necesario > 0.01) {
            // Siempre el monto VIGENTE: si el cajero cambió el monto entre dos
            // ajustes, el aviso y la bitácora deben citar ese, no el primero.
            $this->montoTecleado = (string) $this->monto;
            $this->monto = number_format($necesario, 2, '.', '');
        }
    }

    /**
     * Lo necesario para cancelar HOY. Normalmente capital pendiente + interés
     * devengado a la fecha + excedente vencido. Con "Cancelar hasta la última
     * cuota" el cajero pide expresamente cobrar TODO el interés del
     * cronograma: el modo estricto respeta esa elección (misma fórmula que la
     * tarjeta "Cancelar crédito"). Desde el 28/10 (Antony, crédito 29427:
     * "¿por qué no se paga todo?") ese modo cobra además el excedente de
     * redondeo de las cuotas futuras: es el cronograma entero y no queda saldo.
     */
    private function necesarioParaCancelar(): float
    {
        // "Calcular cancelación" (23/10): interés hasta la cuota elegida + capital − lo pagado.
        if ($this->cancelHasta !== null && ($plan = $this->planCancelacion()) !== null) {
            return CancelacionHastaCuota::monto($plan, $this->cancelHasta);
        }

        $d = $this->deudaCalcs();
        if ($this->cancelUltimaCuota) {
            return round((float) $d['saldo_credito'] + (float) $d['exc_pendiente'], 2);
        }

        return round((float) $d['cap_pendiente_total'] + (float) $d['int_cancelar'] + (float) $d['exc_hoy'], 2);
    }

    /**
     * "Interés completo" (30/09, pedido de Antony, caso 29377): antes del primer
     * vencimiento el interés a la fecha es 0, así que cancelar "solo lo
     * necesario" condona el período entero. Con el switch (el mismo
     * $cancelUltimaCuota de la tarjeta) el mínimo para cancelar es el cronograma
     * completo: si el monto está por debajo, sube a esa cifra —el cajero lo ve
     * en la vista previa antes de cobrar— y lo tecleado se guarda para el aviso.
     * Sin "Cancelado" el switch solo cambia la cotización.
     */
    private function subirMontoAInteresCompleto(): void
    {
        if (! $this->cancel || ! $this->cancelUltimaCuota || ! is_numeric($this->monto)) {
            return;
        }

        $necesario = $this->necesarioParaCancelar();
        if ($necesario - (float) $this->monto > 0.01) {
            $this->montoTecleado = (string) $this->monto;
            $this->monto = number_format($necesario, 2, '.', '');
        }
    }

    /**
     * El switch se puede tocar en el modal de confirmación o junto a
     * "Cancelado": al marcarlo vuelve lo tecleado y sube al cronograma entero;
     * al desmarcarlo vuelve lo tecleado y el modo estricto recorta otra vez.
     * La vista previa, si está abierta, se rehace delante del cajero.
     */
    public function updatedCancelUltimaCuota(): void
    {
        // Cobrar el cronograma entero reemplaza a "Calcular cancelación".
        if ($this->cancelUltimaCuota) {
            $this->cancelHasta = null;
        }

        // Desde el modal, marcarlo antes de responder "¿Cancelar el crédito?"
        // vale como "Sí": cobrar el cronograma entero es cancelar.
        if ($this->cancelUltimaCuota && $this->preview && $this->decisionTotal === '' && $this->cubreTotalidad()) {
            $this->decisionTotal = 'si';
            $this->cancel = true;
        }

        if (! $this->cancel) {
            return;
        }

        $this->restaurarMontoTecleado();
        if ($this->cancelUltimaCuota) {
            $this->subirMontoAInteresCompleto();
        } else {
            $this->ajustarMontoAlCancelar();
        }

        if ($this->preview) {
            $this->preview = $this->construirPreview();
        }
    }

    /**
     * Desmarcar el switch a mano NO resucita el monto anterior: el campo ya
     * muestra el ajustado y esa es la cifra que el cajero está viendo. El "No"
     * del modal sí lo restaura, porque ahí el ticket se rehace delante de él.
     */
    public function updatedCancel(): void
    {
        if (! $this->cancel) {
            $this->montoTecleado = null;
        }
    }

    private function restaurarMontoTecleado(): void
    {
        if ($this->montoTecleado !== null) {
            $this->monto = $this->montoTecleado;
            $this->montoTecleado = null;
        }
    }

    public function pagar(bool $imprimir = false)
    {
        // Modo estricto también aquí (la pantalla puede llegar desfasada) y
        // antes de validar, por lo mismo que en confirmarPago().
        if ($this->cancel) {
            $this->ajustarMontoAlCancelar();
        }

        if ($error = $this->validarCobro()) {
            $this->dispatch('errorAlert', ['message' => $error]);

            return;
        }

        // Cobro que liquida el crédito: no se registra sin una decisión expresa.
        // Es la causa de que quedaran créditos pagados pero Vigentes.
        if ($this->cubreTotalidad() && $this->decisionTotal === '') {
            $this->dispatch('errorAlert', ['message' => 'Este pago cubre el total: indica si se cancela el crédito o queda vigente.']);

            return;
        }

        $calcs = $this->buildCalcs();
        // La fórmula de "Calcular cancelación" con los saldos de ANTES del cobro, para la bitácora.
        $planCancelacion = $this->cancel && $this->cancelHasta !== null ? $this->planCancelacion() : null;

        $massHeaderId = null;
        $totalCobrado = 0.0;

        DB::transaction(function () use ($calcs, $planCancelacion, &$massHeaderId, &$totalCobrado) {
            $tipoPlani = (int) $this->credit->tipo_planilla;
            $obstipo = match ($tipoPlani) {
                1 => 'S.', 3 => 'M.', 4 => 'D.', default => ''
            };
            if ($this->cancel) {
                $obstipo .= 'CANCEL.';
            }

            $totCuotas = $this->credit->installments->count();
            $hora = now()->format('H:i:s');
            // payments.usuario es varchar(50): un nombre más largo tumbaba el cobro con un 1406 (16/10).
            $usuario = mb_substr((string) auth()->user()?->name, 0, 50) ?: null;
            $userId = auth()->id();
            $hqId = auth()->user()?->headquarter_id ?? 1; // C10
            $semodn = $this->credit->moneda ?? 'Soles';
            $totMora = (float) $calcs['total_mora'];
            $diasA = (int) $calcs['dias_atraso'];
            // Solo mora acumulada (20/11): la vigente no se cobra, no se reserva y no deja días de mora.
            if ($this->soloMoraAcumulada()) {
                $totMora = 0.0;
                $diasA = 0;
            }

            // Moras al cancelar (desglosadas): cada switch condona SU mora.
            // La acumulada (Mora Exon. de cuotas pagadas tarde) que no se
            // condona se cobra como pago MORA propio. Se calcula ANTES de
            // distribuir el pago; la teórica se conserva para la bitácora.
            $quitarVigente = $this->cancel && $this->quitarMora;
            $quitarAcum = $this->cancel && $this->quitarMoraAcum;
            $moraExonC = $this->cancel ? collect(MoraExonerada::porCuota($this->credit)) : collect();
            $moraAcumTeorica = round($moraExonC->sum('monto'), 2);
            $moraAcumACobrar = ($this->cancel && ! $quitarAcum) ? $moraAcumTeorica : 0.0;
            // Sin cancelar (13/11): la acumulada de las cuotas elegidas, también ANTES del
            // reparto (la cuota que se paga hoy con atraso no debe colarse en la cuenta).
            $moraAcumElegida = $this->moraAcumuladaElegida();
            $moraAcumElegidaTotal = round(array_sum(array_column($moraAcumElegida, 'monto')), 2);

            // ─── 1) DIAS MORA si hay descuento ─────────────────────────────
            if ($diasA > 0) {
                DB::table('dias_mora')->insert([
                    'credit_id' => $this->credit->id, 'dias' => $diasA, 'dias_descontados' => 0,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }

            // ─── 2) CABECERA pago masivo ───────────────────────────────────
            // amount = SOLO lo realmente cobrado al cliente.
            // Si Reserva Mora está marcada, $totMora se acumula pero NO se cobra → no suma.
            // Las moras manuales (impointe2/impomora) sí se cobran siempre.
            $moraQueSeCobra = ($this->ckmora || $quitarVigente) ? 0 : $totMora;
            $totalGeneral = round(
                $this->monto
                + $moraQueSeCobra
                + $moraAcumACobrar
                + $moraAcumElegidaTotal
                + (float) $this->impointe2
                + (float) $this->impomora,
                2
            );
            $totalCobrado = $totalGeneral;
            $massHeaderId = DB::table('mass_deletions')->insertGetId([
                'credit_id' => $this->credit->id, 'amount' => $totalGeneral, 'date' => $this->fecpag,
                'time' => $hora, 'user' => $usuario, 'advisor' => $this->credit->client?->asesor?->name,
                'performed_by' => $usuario, 'created_at' => now(), 'updated_at' => now(),
                // "Calcular cancelación" (23/10): la cuota elegida; el recibo lista una por una solo hasta ella.
                'hasta_cuota' => $this->cancelHasta,
            ]);

            $isMensualUnaCuota = ($tipoPlani === 3 && (int) $this->credit->cuotas === 1);

            // ─── 2b) CANCELACIÓN ANTICIPADA: condonar interés no corrido ───
            // Si el monto cubre la cancelación a la fecha pero no el cronograma
            // completo, la diferencia es interés futuro no devengado: se rebaja
            // de las últimas cuotas impagas para que el pago cierre el crédito
            // con saldo 0.
            if ($this->cancel) {
                // El excedente es redondeo de comodidad de cobro, no deuda:
                // al cancelar solo se cobra el de cuotas ya vencidas; el de
                // cuotas futuras se condona ANTES de calcular el descuento.
                // Con "Interés completo" se cobra el cronograma entero (28/10):
                // el monto ya trae ese redondeo y no se condona.
                if (! $this->cancelUltimaCuota) {
                    $this->condonarExcedenteFuturo();
                }
                if ($planCancelacion !== null) {
                    $this->corregirCapitalDeMas($planCancelacion);
                }
                $exonerado = $this->condonarInteresFuturo();
                if ($planCancelacion !== null) {
                    DB::table('mass_deletions')->where('id', $massHeaderId)->update(['interes_exonerado' => $exonerado]);
                }
            }

            // ─── 3) DISTRIBUCIÓN DEL MONTO ─────────────────────────────────
            // Track de cuotas tocadas EN ESTE pago (para asociar mora a la primera de ESTE lote).
            $touchedThisPayment = [];

            if ($this->monto > 0) {
                $unpaid = CreditInstallment::where('credit_id', $this->credit->id)
                    ->where('pagado', 0)->orderBy('num_cuota')->get();

                // El reparto lo decide el MotorPagos (LegacyEngine validado por
                // backtest para créditos espejo del legacy; DistribucionPago
                // para cuota uniforme). Devuelve las dos verdades del legacy:
                //  - 'caja': filas para `payments` (lo que leen los reportes)
                //  - 'rows': aplicación normalizada al cronograma + details
                $dist = $this->simularDistribucion((float) $this->monto, $unpaid, $isMensualUnaCuota);

                $porNum = $unpaid->keyBy(fn ($i) => (int) $i->num_cuota);

                // ── 3a) Filas de CAJA (payments) ───────────────────────────
                $pagoPorClave = [];   // "num|tipo" → payment_id (para enlazar details)
                $ultimoPagoId = null;
                foreach ($dist['caja'] as $r) {
                    $ins = $porNum->get($r['num']);
                    if (! $ins) {
                        continue;
                    }
                    $tipo = match ($r['tipo']) {
                        'C' => 'CAPITAL', 'I' => 'INTERES', 'E' => 'EXCEDENTE'
                    };
                    $diasInt = $ins->fecha_vencimiento
                        ? abs((int) Carbon::parse($ins->fecha_vencimiento)->diffInDays(now(), false))
                        : 0;
                    $detalle = match ($r['tipo']) {
                        'C' => "Pago : {$this->credit->id} Cuota:  {$ins->num_cuota}/{$totCuotas}",
                        'I' => "Pago : {$this->credit->id} Interes:  {$ins->num_cuota}/{$totCuotas} Dias : {$diasInt}",
                        'E' => "Pago : {$this->credit->id} Excedente:  {$ins->num_cuota}/{$totCuotas}",
                    };
                    $p = Payment::create([
                        'credit_id' => $this->credit->id, 'installment_id' => $ins->id,
                        'modo' => 'CREDITO', 'tipo' => $tipo, 'documento' => $tipo,
                        'fecha' => $this->fecpag, 'hora' => $hora, 'monto' => $r['monto'], 'moneda' => $semodn,
                        'detalle' => $detalle,
                        'asesor' => $this->credit->asesor, 'usuario' => $usuario, 'user_id' => $userId,
                        'headquarter_id' => $hqId, 'latitud' => $this->latitud, 'longitud' => $this->longitud,
                    ]);
                    $pagoPorClave[$r['num'].'|'.$r['tipo']] = $p->id;
                    $ultimoPagoId = $p->id;
                }

                // ── 3b) Aplicación al CRONOGRAMA + details ─────────────────
                // Los details siguen la aplicación (verdad del cronograma):
                // la reversa de Eliminar Masivo des-aplica exacto. Cada detail
                // se enlaza al payment de su cuota/tipo; si la caja lo registró
                // con otra etiqueta (divergencia legacy), al de la misma cuota
                // o al último de la operación.
                foreach ($dist['rows'] as $row) {
                    /** @var CreditInstallment $ins */
                    $ins = $row['ins'];
                    $payCap = $row['cap'];
                    $payInt = $row['int'];
                    $payExc = $row['exc'];
                    $num = (int) $ins->num_cuota;

                    if ($payCap > 0.001) {
                        DB::table('mass_deletion_details')->insert([
                            'mass_deletion_id' => $massHeaderId, 'installment_id' => $ins->id,
                            'payment_id' => $pagoPorClave[$num.'|C'] ?? $pagoPorClave[$num.'|I'] ?? $ultimoPagoId,
                            'amount' => $payCap, 'fecha' => now(), 'tipo' => 'C',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $ins->importe_aplicado = (float) $ins->importe_aplicado + $payCap;
                    }

                    if ($payInt > 0.001) {
                        DB::table('mass_deletion_details')->insert([
                            'mass_deletion_id' => $massHeaderId, 'installment_id' => $ins->id,
                            'payment_id' => $pagoPorClave[$num.'|I'] ?? $pagoPorClave[$num.'|C'] ?? $ultimoPagoId,
                            'amount' => $payInt, 'fecha' => now(), 'tipo' => 'I',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $ins->interes_aplicado = (float) $ins->interes_aplicado + $payInt;
                    }

                    if ($payExc > 0.001) {
                        DB::table('mass_deletion_details')->insert([
                            'mass_deletion_id' => $massHeaderId, 'installment_id' => $ins->id,
                            'payment_id' => $pagoPorClave[$num.'|E'] ?? $ultimoPagoId,
                            'amount' => $payExc, 'fecha' => now(), 'tipo' => 'E',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $ins->excedente_aplicado = (float) $ins->excedente_aplicado + $payExc;
                    }

                    if ($payCap > 0.001 || $payInt > 0.001 || $payExc > 0.001) {
                        $touchedThisPayment[] = $ins->id;
                    }

                    $totApli = (float) $ins->importe_aplicado + (float) $ins->interes_aplicado + (float) $ins->excedente_aplicado;
                    $totEsperado = (float) $ins->importe_cuota + (float) $ins->importe_interes + (float) $ins->importe_excedente;
                    if ($totApli >= $totEsperado - 0.001) {
                        $ins->pagado = 1;
                        $ins->fecha_pago = $this->fecpag;
                        $ins->observacion = $obstipo;
                    }
                    $ins->usuario = $usuario;
                    $ins->save();
                }
            }

            // ─── 4) MORA INTERÉS manual (impointe2) ────────────────────────
            // C6: el legacy actualiza columna `impomorai` (mora INTERÉS), separada de `impomora` (mora capital).
            // En Laravel: actualiza `mora_interes` (no `importe_mora` que es mora capital).
            if ($this->impointe2 > 0.001) {
                $p = $this->createMoraPayment(
                    'MORA INTERES',
                    $this->impointe2,
                    "Mora Interes Dias : {$diasA}",
                    $hora, $usuario, $userId, $hqId, $semodn
                );
                $insTarget = $this->idpre ? CreditInstallment::find($this->idpre) : null;
                if ($insTarget && $insTarget->credit_id === $this->credit->id) {
                    DB::table('credit_installments')->where('id', $insTarget->id)
                        ->increment('mora_interes', $this->impointe2); // C6
                    DB::table('mass_deletion_details')->insert([
                        'mass_deletion_id' => $massHeaderId, 'installment_id' => $insTarget->id, 'payment_id' => $p->id,
                        'amount' => $this->impointe2, 'fecha' => now(), 'tipo' => 'M',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            // ─── 5) MORA AUTO-CALCULADA (totmoraapa) ───────────────────────
            // Se asocia a la PRIMERA cuota tocada hoy (origen del atraso) o, si no hay
            // ninguna, a la primera cuota vencida pendiente. Más intuitivo que el legacy.
            $moraPaymentId = null;
            if ($totMora > 0.001 && ! $this->ckmora && ! $quitarVigente) {
                $insTarget = $this->primeraCuotaParaMora($touchedThisPayment);

                $moraDetalle = ($calcs['mora_manual'] ?? false) ? 'Mora de cuota' : "Mora Acumulada Dias : {$diasA}";
                $p = $this->createMoraPayment('MORA', $totMora, $moraDetalle, $hora, $usuario, $userId, $hqId, $semodn);
                $moraPaymentId = $p->id;
                if ($insTarget) {
                    DB::table('credit_installments')->where('id', $insTarget->id)
                        ->increment('importe_mora', $totMora);
                    DB::table('mass_deletion_details')->insert([
                        'mass_deletion_id' => $massHeaderId, 'installment_id' => $insTarget->id, 'payment_id' => $p->id,
                        'amount' => $totMora, 'fecha' => now(), 'tipo' => 'M',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            // ─── 5b) BITÁCORA DEL AJUSTE DE MORA ───────────────────────────
            // Se registra SIEMPRE que el override cambió el monto, incluso si lo
            // dejó en 0 (mora perdonada entera): ahí no hay pago MORA que mirar,
            // y es justo el caso que más importa poder auditar.
            if ($calcs['mora_ajustada'] ?? false) {
                $moraCalc = (float) $calcs['total_mora_calc'];
                $motivo = trim((string) $this->moraMotivo);

                // mora_cobrada = lo que ENTRÓ a caja (antes registraba el monto
                // del override aunque una reserva o condonación lo dejara en 0).
                DB::table('mora_overrides')->insert([
                    'credit_id' => $this->credit->id,
                    'payment_id' => $moraPaymentId,
                    'mass_deletion_id' => $massHeaderId,
                    'tipo' => 'ajuste',
                    'mora_calculada' => round($moraCalc, 2),
                    'mora_cobrada' => round($moraQueSeCobra, 2),
                    'diferencia' => round($moraQueSeCobra - $moraCalc, 2),
                    'dias_atraso' => $diasA,
                    'mora_diaria' => round((float) $calcs['mora_rate'], 2),
                    'motivo' => $motivo,
                    'fecha' => $this->fecpag,
                    'user_id' => $userId,
                    'usuario' => $usuario,
                    'created_at' => now(), 'updated_at' => now(),
                ]);

                // Dentro de la transacción a propósito: si el cobro se cae, el
                // rastro del ajuste se cae con él (no queda auditoría fantasma).
                Audit::log(
                    'Ajustó la mora del crédito #'.$this->credit->id.': calculada S/ '
                        .number_format($moraCalc, 2).' → cobrada S/ '.number_format($moraQueSeCobra, 2)
                        .' ('.$motivo.')',
                    $this->credit,
                    [
                        'mora_calculada' => round($moraCalc, 2),
                        'mora_cobrada' => round($moraQueSeCobra, 2),
                        'diferencia' => round($moraQueSeCobra - $moraCalc, 2),
                        'dias_atraso' => $diasA,
                        'motivo' => $motivo,
                        'fecha' => $this->fecpag,
                    ]
                );
            }

            // ─── 5c) BITÁCORA DE CONDONACIONES (switches al cancelar) ──────
            // Cada condonación deja su fila: antes perdonar TODO con el switch
            // no dejaba rastro mientras ajustar S/1 exigía motivo.
            $motivoCond = trim((string) $this->condonarMotivo);
            if ($quitarVigente && (float) $calcs['total_mora_calc'] > 0.001) {
                $condVig = round((float) $calcs['total_mora_calc'], 2);
                DB::table('mora_overrides')->insert([
                    'credit_id' => $this->credit->id,
                    'payment_id' => null,
                    'mass_deletion_id' => $massHeaderId,
                    'tipo' => 'condonacion-vigente',
                    'mora_calculada' => $condVig,
                    'mora_cobrada' => 0,
                    'diferencia' => -$condVig,
                    'dias_atraso' => $diasA,
                    'mora_diaria' => round((float) $calcs['mora_rate'], 2),
                    'motivo' => $motivoCond,
                    'fecha' => $this->fecpag,
                    'user_id' => $userId,
                    'usuario' => $usuario,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::log('Condonó la mora vigente del crédito #'.$this->credit->id
                    .' al cancelar: S/ '.number_format($condVig, 2).' ('.$motivoCond.')', $this->credit);
            }
            if ($quitarAcum && $moraAcumTeorica > 0.001) {
                DB::table('mora_overrides')->insert([
                    'credit_id' => $this->credit->id,
                    'payment_id' => null,
                    'mass_deletion_id' => $massHeaderId,
                    'tipo' => 'condonacion-acumulada',
                    'mora_calculada' => $moraAcumTeorica,
                    'mora_cobrada' => 0,
                    'diferencia' => -$moraAcumTeorica,
                    'dias_atraso' => (int) $moraExonC->sum('dias'),
                    'mora_diaria' => 0,
                    'motivo' => $motivoCond,
                    'fecha' => $this->fecpag,
                    'user_id' => $userId,
                    'usuario' => $usuario,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                Audit::log('Condonó la mora acumulada del crédito #'.$this->credit->id
                    .' al cancelar: S/ '.number_format($moraAcumTeorica, 2).' ('.$motivoCond.')', $this->credit);
            }

            // ─── 7) MORA CAPITAL manual (impomora) ─────────────────────────
            if ($this->impomora > 0.001) {
                $this->createMoraPayment('MORA CAPITAL', $this->impomora, "Mora Capital Dias : {$diasA}", $hora, $usuario, $userId, $hqId, $semodn);
                if ($this->idpre) {
                    DB::table('credit_installments')->where('id', $this->idpre)
                        ->increment('importe_mora', $this->impomora);
                }
            }

            // ─── 7b) MORA ACUMULADA cobrada al cancelar (pago MORA propio) ─
            // Documento 'MORA ACUM.' → entra a los reportes de caja como mora
            // (tipo=MORA / LIKE 'MORA%') y queda distinguible de la vigente.
            if ($moraAcumACobrar > 0.001) {
                $this->createMoraPayment('MORA ACUM.', $moraAcumACobrar, 'Mora Acumulada Cancelacion', $hora, $usuario, $userId, $hqId, $semodn);
            }

            // ─── 7c) MORA ACUMULADA cobrada con el crédito vigente (13/11) ─
            // Un pago MORA ACUM. por cuota, anotado en esa misma cuota: importe_mora
            // sube (MoraPagada lo cuenta como mora propia de la cuota y MoraExonerada
            // deja de mostrarla) y la fila 'MA' permite revertirlo sin tocar la cuota.
            // No es 'M' a propósito: MoraPagada repartiría la 'M' entre las cuotas que
            // este cobro paga con atraso, que no son las que generaron esta mora.
            foreach ($moraAcumElegida as $acum) {
                $p = $this->createMoraPayment('MORA ACUM.', $acum['monto'], "Mora Acumulada Cuota {$acum['num']} Dias : {$acum['dias']}", $hora, $usuario, $userId, $hqId, $semodn);
                DB::table('credit_installments')->where('id', $acum['id'])->increment('importe_mora', $acum['monto']);
                DB::table('mass_deletion_details')->insert([
                    'mass_deletion_id' => $massHeaderId, 'installment_id' => $acum['id'], 'payment_id' => $p->id,
                    'amount' => $acum['monto'], 'fecha' => now(), 'tipo' => 'MA',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            if ($moraAcumElegida !== []) {
                Audit::log('Cobró la mora acumulada del crédito #'.$this->credit->id.': '
                    .collect($moraAcumElegida)->map(fn ($a) => 'cuota '.$a['num'].' ('.$a['dias'].' '.($a['dias'] === 1 ? 'día' : 'días').') S/ '.number_format($a['monto'], 2)
                        // Cobro parcial: el resto sigue como mora acumulada.
                        .match (true) {
                            $a['monto'] < $a['debe'] - 0.001 => ' de '.number_format($a['debe'], 2),
                            $a['monto'] > $a['debe'] + 0.001 => ' (debía '.number_format($a['debe'], 2).', con redondeo)',
                            default => '',
                        })->implode(', '),
                    $this->credit, ['mass_deletion_id' => $massHeaderId, 'cuotas' => $moraAcumElegida, 'total' => $moraAcumElegidaTotal]);
            }

            // Al cancelar, la mora reservada del crédito muere con él
            // (se cobró como MORA ACUM. o se perdonó con "quitar moras").
            if ($this->cancel) {
                DB::table('mora_acumulada')->where('credit_id', $this->credit->id)->delete();
            }

            // ─── 8) RESERVA MORA (ckmora) UPSERT ───────────────────────────
            // Reserva + cancelar → la mora se PERDONA (no se acumula): no tiene
            // sentido dejar mora como deuda futura sobre un crédito que se cierra.
            // Reserva + sin cancelar → acumula en mora_acumulada para cobrarla
            // más adelante (deuda viva).
            if ($this->ckmora && ! $this->cancel && $totMora > 0.001) {
                $existing = DB::table('mora_acumulada')->where('credit_id', $this->credit->id)->first();
                if ($existing) {
                    DB::table('mora_acumulada')->where('credit_id', $this->credit->id)->update([
                        'dias' => DB::raw('dias + '.(int) $diasA),
                        'importe' => DB::raw('importe + '.(float) $totMora),
                        'updated_at' => now(),
                    ]);
                } else {
                    DB::table('mora_acumulada')->insert([
                        'credit_id' => $this->credit->id, 'importe' => $totMora, 'dias' => $diasA,
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }

            // ─── 9) OBSERVACIÓN libre ──────────────────────────────────────
            if ($this->obs && $this->idpre) {
                DB::table('credit_installments')->where('id', $this->idpre)
                    ->update(['observacion' => $this->obs]);
            }

            // ─── 10) Marcar Cancelado SOLO si el usuario lo marcó ──────────
            // C8: el legacy NO auto-cancela cuando saldo=0; solo cancela si cancel=on.
            if ($this->cancel) {
                $this->credit->situacion = 'Cancelado';
                $this->credit->fecha_cancelacion = $this->fecpag;
                $this->credit->estado = 0;
                $this->credit->save();
            }

            // ─── 11) PAGO VÍA DEPÓSITO: egreso automático ──────────────────
            // El dinero entró al banco, no a la caja física: se registra el
            // egreso "Dep. ..." que el personal digitaba a mano (~20/día),
            // con los MISMOS campos que los manuales (los reportes lo
            // levantan sin cambios) y vinculado al cobro para la reversa.
            if ($this->metodoPago === 'deposito') {
                $egreso = Expense::create([
                    'date' => $this->fecpag,
                    'modo' => 'Otros',
                    'documento' => 'GUIA',
                    'caja' => 1,
                    'reason' => 'Banco',
                    'detail' => $this->descripcionEgresoDeposito(),
                    'total' => round($totalCobrado, 2),
                    'document_type' => 'Voucher',
                    'in_charge' => $this->nombreCortoUsuario(),
                    'user_id' => auth()->id(),
                    'headquarter_id' => auth()->user()?->headquarter_id ?? 1,
                    'mass_deletion_id' => $massHeaderId,
                ]);
                $this->egresoCreadoId = $egreso->id;
            }
        });

        // Foto del voucher: fuera de la transacción (mover archivos no es
        // transaccional); si falla, el egreso queda sin foto y se avisa.
        if ($this->egresoCreadoId && $this->voucherFoto) {
            try {
                $egreso = Expense::find($this->egresoCreadoId);
                if ($egreso) {
                    $this->storeExpenseAttachments($egreso, [$this->voucherFoto]);
                }
            } catch (\Throwable $e) {
                report($e);
                $this->dispatch('errorAlert', ['message' => 'El pago se registró, pero la foto del voucher no pudo guardarse: '.$e->getMessage()]);
            }
        }

        Audit::log(
            "Registró pago de {$this->monto} en el crédito #{$this->credit->id}".($this->cancel ? ' (canceló el crédito)' : '')
            .($planCancelacion !== null ? " con interés hasta la cuota {$this->cancelHasta}" : '')
            .($this->esSoloMontoDelCalculo()
                ? ' (monto de Calcular pagos → Cancelación '
                    .($this->cancelHasta !== null ? "con interés hasta la cuota {$this->cancelHasta}" : 'con capital e interés a la fecha')
                    .'; el crédito queda vigente)'
                : '')
            .($this->cancel && $this->montoTecleado !== null
                ? " — ajustado desde {$this->montoTecleado}: ".($this->cancelUltimaCuota ? 'cronograma completo (interés completo)' : 'solo lo necesario para cancelar')
                : '')
                .($this->metodoPago === 'deposito' ? ' vía depósito ('.$this->depCanal.')' : ''),
            $this->credit,
            ['monto' => $this->monto, 'fecha' => $this->fecpag]
            + ($planCancelacion !== null ? ['cancelacion' => [
                'hasta_cuota' => $this->cancelHasta,
                'interes_cuota' => $planCancelacion['interes_cuota'],
                'capital' => $planCancelacion['capital'],
                'pagado' => $planCancelacion['pagado'],
            ]] : [])
        );

        // Se queda en la pantalla de pagos (cobranza en serie): cierra el
        // modal, limpia el formulario y recarga el crédito con el cronograma
        // ya actualizado. La confirmación queda en el aviso discreto de
        // "último cobro", sin alerta que tape la pantalla.
        $this->lastTicketId = $massHeaderId;
        $this->ultimoCobro = [
            'numero' => str_pad((string) $massHeaderId, 6, '0', STR_PAD_LEFT),
            'total' => round($totalCobrado, 2),
        ];

        $this->reset([
            'monto', 'obs', 'ckmora', 'cancel', 'impointe2', 'impomora',
            'moraAcumCuotas', 'moraAcumFilas',
            'idpre', 'moraManual', 'moraMotivo', 'quitarMora', 'quitarMoraAcum', 'condonarMotivo', 'cancelUltimaCuota', 'decisionTotal', 'montoTecleado', 'cancelHasta', 'montoDeCancelacion',
            'metodoPago', 'depBanco', 'depCuenta', 'depCuentaOtra', 'depCanal',
            'depFecha', 'voucherFoto', 'egresoCreadoId',
        ]);
        $this->preview = [];
        $this->resetValidation();
        $this->planCancelacionCache = false;   // el cronograma cambió con este cobro

        $this->credit = Credit::with([
            'client.asesor:id,name',
            'installments' => fn ($q) => $q->orderBy('num_cuota'),
        ])->find($this->credit->id);

        $this->dispatch('ticket-close');

        if ($imprimir) {
            $this->imprimirTicket(app(TicketPrinter::class));
        }
    }

    /**
     * Imprime el recibo del último cobro en la ticketera (ESC/POS), igual que
     * el botón de la ficha del crédito. NO se imprime desde el navegador: la
     * ticketera está instalada con driver PostScript y ese camino le manda la
     * página renderizada, que ella escupe como texto basura.
     */
    public function imprimirTicket(TicketPrinter $printer): void
    {
        if (! $this->lastTicketId) {
            return;
        }

        $masivo = MassDeletion::with([
            'credit.client',
            'credit.headquarter:id,name',
            'details.installment:id,num_cuota',
        ])->find($this->lastTicketId);

        if (! $masivo) {
            $this->dispatch('errorAlert', ['message' => 'No se encontró el cobro a imprimir.']);

            return;
        }

        try {
            $printer->printPayment($masivo);
            // Éxito: se refleja en el aviso discreto, sin alerta encima.
            $this->ultimoCobro['impreso'] = true;
        } catch (\Throwable $e) {
            // El fallo sí interrumpe: el cajero necesita saber que no salió.
            $this->dispatch('errorAlert', ['message' => 'Error al imprimir: '.$e->getMessage()]);
        }
    }

    /**
     * Cronograma tal como quedará justo antes de repartir el monto: si el
     * cobro cancela el crédito, aplica EN MEMORIA las mismas condonaciones
     * que hace pagar() en la BD (excedente e interés futuros no devengados).
     * Nada de esto se guarda; es solo para simular el reparto.
     */
    private function cronogramaSimulado(): Collection
    {
        $all = CreditInstallment::where('credit_id', $this->credit->id)
            ->orderBy('num_cuota')->get();

        if (! $this->cancel) {
            return $all;
        }

        // Espejo de condonarExcedenteFuturo() (con "Interés completo" no se condona)
        foreach ($this->cancelUltimaCuota ? [] : $all as $ins) {
            if ((int) $ins->pagado === 0
                && $ins->fecha_vencimiento
                && Carbon::parse($ins->fecha_vencimiento)->gt(Carbon::parse($this->fecpag))
                && (float) $ins->importe_excedente > (float) $ins->excedente_aplicado) {
                $ins->importe_excedente = (float) $ins->excedente_aplicado;
            }
        }

        // Espejo de corregirCapitalDeMas() ("Calcular cancelación")
        if ($this->cancelHasta !== null && ($plan = $this->planCancelacion()) !== null && $plan['capital_de_mas'] > 0.001) {
            $ultima = $all->sortByDesc('num_cuota')->first();
            $ultima->importe_cuota = round((float) $ultima->importe_cuota - (float) $plan['capital_de_mas'], 2);
        }

        // Espejo de condonarInteresFuturo()
        $saldoPend = $this->saldoDe($all);
        $porCondonar = round($saldoPend - (float) $this->monto, 2);

        if ($porCondonar > 0.01) {
            foreach ($all->where('pagado', 0)->sortByDesc('num_cuota') as $ins) {
                if ($porCondonar <= 0.005) {
                    break;
                }
                $intPend = max(0, (float) $ins->importe_interes - (float) $ins->interes_aplicado);
                if ($intPend <= 0) {
                    continue;
                }
                $rebaja = min($intPend, $porCondonar);
                $ins->importe_interes = round((float) $ins->importe_interes - $rebaja, 2);
                $porCondonar = round($porCondonar - $rebaja, 2);
            }
        }

        return $all;
    }

    /** Saldo pendiente de un cronograma en memoria (capital + interés + excedente). */
    private function saldoDe(Collection $cuotas): float
    {
        return round($cuotas->sum(fn ($i) => (float) $i->importe_cuota + (float) $i->importe_interes + (float) $i->importe_excedente
            - (float) $i->importe_aplicado - (float) $i->interes_aplicado - (float) $i->excedente_aplicado), 2);
    }

    /**
     * Recibo que se va a emitir, calculado sin escribir nada. Mismos números
     * y mismos criterios que TicketPrinter: "Cuotas" son las que reciben
     * capital y "Mora" es solo la que queda asociada a una cuota, aunque el
     * TOTAL sí incluye toda la mora cobrada.
     */
    private function construirPreview(): array
    {
        $calcs = $this->buildCalcs();
        $cronograma = $this->cronogramaSimulado();
        $unpaid = $cronograma->where('pagado', 0)->sortBy('num_cuota')->values();

        $isMensualUnaCuota = ((int) $this->credit->tipo_planilla === 3 && (int) $this->credit->cuotas === 1);
        $dist = $this->simularDistribucion((float) $this->monto, $unpaid, $isMensualUnaCuota);

        $totMora = (float) $calcs['total_mora'];
        // Solo mora acumulada (20/11): la vigente queda fuera del cobro; el modal lo avisa.
        $moraVigenteFuera = null;
        if ($this->soloMoraAcumulada()) {
            if ($totMora > 0.001) {
                $moraVigenteFuera = ['cuota' => $calcs['mora_cuota'] ?? null, 'monto' => round($totMora, 2)];
            }
            $totMora = 0.0;
        }
        $quitarVigente = $this->cancel && $this->quitarMora;
        $quitarAcum = $this->cancel && $this->quitarMoraAcum;
        $moraAcumTeorica = $this->cancel
            ? round(collect(MoraExonerada::porCuota($this->credit))->sum('monto'), 2)
            : 0.0;
        $moraAcum = ($this->cancel && ! $quitarAcum) ? $moraAcumTeorica : 0.0;
        // Sin cancelar: la acumulada de las cuotas elegidas con "Cobrar mora acumulada" (13/11).
        $moraAcumElegida = $this->moraAcumuladaElegida();
        if ($moraAcumElegida !== []) {
            $moraAcum = round(array_sum(array_column($moraAcumElegida, 'monto')), 2);
        }
        $moraQueSeCobra = ($this->ckmora || $quitarVigente) ? 0.0 : $totMora;

        $moraTicket = $moraQueSeCobra;
        if ((float) $this->impointe2 > 0.001 && $this->idpre) {
            $moraTicket += (float) $this->impointe2;
        }

        $total = round(
            (float) $this->monto + $moraQueSeCobra + $moraAcum
            + (float) $this->impointe2 + (float) $this->impomora,
            2
        );

        $aplicado = $dist['capital'] + $dist['interes'] + $dist['excedente'];
        $saldo = $this->cancel ? 0.0 : round($this->saldoDe($cronograma) - $aplicado, 2);

        // Desglose POR CUOTA igual que el ticket (16/10, Antony: "no me sale el amortizado"): cuánto
        // recibe cada cuota en este cobro, "(amortizada)" solo si no queda completa y debajo su saldo.
        // Una misma cuota puede venir en varias filas (interés y capital por separado).
        $porCuota = [];
        foreach ($dist['rows'] as $row) {
            $ins = $row['ins'];
            $num = (int) $ins->num_cuota;
            $recibe = (float) $row['cap'] + (float) $row['int'] + (float) $row['exc'];
            if ($recibe < 0.001) {
                continue;
            }
            $pendienteAntes = (float) $ins->importe_cuota + (float) $ins->importe_interes + (float) $ins->importe_excedente
                - (float) $ins->importe_aplicado - (float) $ins->interes_aplicado - (float) $ins->excedente_aplicado;
            $porCuota[$num]['monto'] = ($porCuota[$num]['monto'] ?? 0.0) + $recibe;
            $porCuota[$num]['pendiente'] = $pendienteAntes;
            $porCuota[$num]['cuota'] = (float) $ins->importe_cuota + (float) $ins->importe_interes + (float) $ins->importe_excedente;
        }
        ksort($porCuota);
        $detalleCuotas = [];
        foreach ($porCuota as $num => $info) {
            $saldoCuota = max(0.0, round($info['pendiente'] - $info['monto'], 2));
            $detalleCuotas[] = [
                'num' => $num, 'monto' => round($info['monto'], 2), 'parcial' => $saldoCuota > 0.001, 'saldo' => $saldoCuota,
                'pago_saldo' => $saldoCuota <= 0.001 && $info['monto'] < $info['cuota'] - 0.01,
            ];
        }

        // Disclaimer del modal (08/09): "cubre el total" confundía porque la
        // pantalla dice "Saldo Pendiente 15,000" (cronograma completo, con
        // interés futuro) y el umbral de cancelación es menor (capital +
        // interés devengado a la fecha). El aviso ahora muestra esa cuenta y
        // cuánto interés futuro se condona SOLO si se cancela — que es lo
        // mismo que quedaría pendiente si se deja vigente (saldo − monto).
        $dc = $this->deudaCalcs();
        $saldoCron = (float) $calcs['saldo_pendiente'];
        $condona = round(max(0.0, $saldoCron - (float) $this->monto), 2);
        // Rama "Sí": se cobra lo necesario y se condona el resto del cronograma.
        // Rama "No": se aplica lo que el cajero tecleó (si el modo estricto ya
        // lo recortó, el original) y queda la diferencia.
        $necesarioCancelar = $this->necesarioParaCancelar();
        $montoVigente = round((float) ($this->montoTecleado ?? $this->monto), 2);
        $condonaSi = round(max(0.0, $saldoCron - $necesarioCancelar), 2);
        $quedaNo = round(max(0.0, $saldoCron - $montoVigente), 2);
        // Mismo corte que condonarInteresFuturo(): un centavo de tolerancia
        // no se condona, así que tampoco se anuncia.
        $condona = $condona <= 0.01 ? 0.0 : $condona;
        $condonaSi = $condonaSi <= 0.01 ? 0.0 : $condonaSi;
        $quedaNo = $quedaNo <= 0.01 ? 0.0 : $quedaNo;

        $client = $this->credit->client;
        $nombre = $client
            ? trim(($client->apellido_pat ?? '').' '.($client->apellido_mat ?? '').' '.($client->nombre ?? ''))
            : null;
        $cuentaCancelacion = $this->cuentaCancelacionHasta();
        // 23/10 (Antony): con "Calcular cancelación", cancele o quede vigente, el recibo lista solo hasta la cuota elegida.
        $agrupado = $cuentaCancelacion !== null
            ? CancelacionHastaCuota::agrupar($detalleCuotas, $cuentaCancelacion['cuota'], $this->cancel)
            : null;

        return [
            'sede' => $this->credit->headquarter?->name,
            'cliente' => $nombre ?: null,
            'documento' => ($client && $client->documento)
                ? trim(($client->tipo_documento ?? 'DNI').' '.$client->documento)
                : null,
            'credit_id' => (int) $this->credit->id,
            'fecha' => Carbon::parse($this->fecpag)->format('d/m/Y'),
            'cuotas' => $agrupado['cuotas'] ?? $dist['cuotas'],
            'detalle_cuotas' => $agrupado['detalle'] ?? $detalleCuotas,
            // Lo que va a las cuotas siguientes a la elegida en "Calcular cancelación", en una línea.
            'resto_cuotas' => $agrupado['resto'] ?? null,
            // Misma regla que el ticket (30/10): también con una sola cuota si no es todo el total.
            'detalle_cuotas_visible' => TicketPrinter::detalleVisible($detalleCuotas, $total),
            'capital' => $dist['capital'],
            'interes' => $dist['interes'],
            'excedente' => $dist['excedente'],
            'mora' => round($moraTicket, 2),
            // Veredicto del modal: qué se cobra y qué se condona de cada mora
            'mora_cobrar' => round($moraQueSeCobra, 2),
            'mora_acum_cobrar' => round($moraAcum, 2),
            // Línea propia del recibo, igual que el ticket (TicketPrinter, filas 'MA').
            'mora_acum_cuotas' => array_column($moraAcumElegida, 'num'),
            'condonada_vigente' => ($quitarVigente && (float) $calcs['total_mora_calc'] > 0.001)
                ? round((float) $calcs['total_mora_calc'], 2) : 0.0,
            'condonada_acum' => ($quitarAcum && $moraAcumTeorica > 0.001) ? $moraAcumTeorica : 0.0,
            'condonar_motivo' => trim((string) $this->condonarMotivo),
            'total' => $total,
            'saldo' => max(0.0, $saldo),
            'cancela' => $this->cancel,
            // Para la pregunta del modal cuando el cobro liquida el crédito.
            'cubre_total' => $this->cubreTotalidad(),
            // 06/11: monto de la pestaña "Cancelación" con el crédito vigente (no se pregunta si se cancela).
            'solo_monto' => $this->esSoloMontoDelCalculo(),
            // "Calcular cancelación": la cuenta que eligió el cajero, para mostrarla en el aviso,
            // y las líneas que llevará el recibo (cuota elegida e interés exonerado).
            'cancelacion_hasta' => $cuentaCancelacion,
            // Solo si este cobro cancela: con "No, dejarlo vigente" no se exonera nada.
            'recibo_cancelacion' => $cuentaCancelacion !== null && $this->cancel
                ? CancelacionHastaCuota::lineasRecibo($cuentaCancelacion['cuota'], $cuentaCancelacion['ultima'], $cuentaCancelacion['exonerado'])
                : null,
            'cancelar_cap_int' => $dc['cancelar_cap_int'],
            'cap_pendiente_total' => round((float) $dc['cap_pendiente_total'], 2),
            'int_cancelar' => round((float) $dc['int_cancelar'], 2),
            // Excedente de redondeo vencido: entra en el umbral, así que la
            // cuenta del aviso lo muestra cuando existe (cuota uniforme). Con
            // "Interés completo" es el de todas las cuotas (28/10).
            'exc_venc' => round((float) ($this->cancelUltimaCuota ? $dc['exc_pendiente'] : $dc['exc_hoy']), 2),
            'saldo_pendiente' => round((float) $calcs['saldo_pendiente'], 2),
            'condona' => $condona,
            // Modo estricto: lo tecleado antes del ajuste (null si no hubo).
            'monto' => round((float) $this->monto, 2),
            'monto_tecleado' => $this->montoTecleado !== null ? round((float) $this->montoTecleado, 2) : null,
            // Las dos ramas de la decisión, cada una con SU cifra, para que el
            // cajero sepa qué pasa con cada respuesta ANTES de elegir. Antes
            // ambas mostraban 'condona' (la del monto vigente), que es la de
            // "No" y quedaba falsa para "Sí" en cuanto el modo estricto recorta.
            'monto_si_cancela' => $necesarioCancelar,
            // Lo que costaría cancelar con "Interés completo" (cronograma entero:
            // capital + todo el interés pendiente + el excedente de todas las
            // cuotas), para ofrecerlo en el modal cuando cancelar hoy condonaría interés.
            'monto_interes_completo' => round((float) $dc['saldo_credito'] + (float) $dc['exc_pendiente'], 2),
            'monto_si_vigente' => $montoVigente,
            'condona_si_cancela' => $condonaSi,
            'queda_si_vigente' => $quedaNo,
            'hasta_ultima_cuota' => $this->cancelUltimaCuota,
            'mora_pendiente' => round($totMora, 2),
            // Cobro solo de mora acumulada: la vigente que NO entra (cuota y monto), para avisarlo.
            'mora_vigente_fuera' => $moraVigenteFuera,
            'reserva_mora' => $this->ckmora && ! $this->cancel && $totMora > 0.001,
            // Ajuste manual de mora: se muestra en el modal para que quede a la
            // vista de quien confirma (antes solo se veía el monto final).
            'mora_ajustada' => $calcs['mora_ajustada'] ?? false,
            'mora_calculada' => round((float) ($calcs['total_mora_calc'] ?? 0), 2),
            // El valor ajustado en sí: NO usar 'mora' (esa es la del ticket, que
            // puede llevar mora interés o quedar en 0 si hay reserva).
            'mora_ajuste_final' => round($totMora, 2),
            'mora_motivo' => trim((string) $this->moraMotivo),
            // Pago vía depósito: método para el ticket + egreso que se
            // generará (transparencia total en el modal de confirmación).
            'metodo' => $this->metodoPago === 'deposito' ? "{$this->depCanal} - {$this->depBanco}" : null,
            'egreso' => $this->metodoPago === 'deposito' ? $this->descripcionEgresoDeposito() : null,
        ];
    }

    /**
     * Reparte un monto sobre las cuotas impagas SIN tocar nada. La usan tanto
     * pagar() (para persistir) como la vista previa del ticket, de modo que
     * lo que el cajero confirma en pantalla es exactamente lo que se cobra.
     * Delegado en App\Services\Payments\DistribucionPago (motor espejo del
     * legacy, validable con `payments:backtest-legacy`); ahí vive la regla
     * del sobrante por operación y su documentación.
     *
     * @param  iterable  $unpaid  cuotas impagas ordenadas por num_cuota
     * @return array{
     *   rows: array<int, array{ins: mixed, cap: float, int: float, exc: float}>,
     *   capital: float, interes: float, excedente: float, cuotas: array<int, int>
     * }
     */
    private function simularDistribucion(float $monto, iterable $unpaid, bool $isMensualUnaCuota): array
    {
        return app(MotorPagos::class)
            ->distribuir($monto, $unpaid, $isMensualUnaCuota, $this->esCuotaUniforme());
    }

    /**
     * Cancelación anticipada: condona el interés futuro no devengado.
     * Descuento = saldo pendiente del cronograma − monto pagado. Se rebaja
     * del interés de las cuotas impagas empezando por la ÚLTIMA (el interés
     * más lejano es el menos devengado), y queda auditado.
     */
    /**
     * Cancelación: condona el excedente de redondeo (cuota uniforme) de las
     * cuotas que aún no vencen a la fecha de pago. El de cuotas ya vencidas
     * se mantiene (se cobra como parte de la deuda al día).
     */
    /**
     * "Calcular cancelación": la fórmula usa el capital del préstamo. Si la última cuota
     * lleva céntimos de capital de más (CancelacionHastaCuota::plan, `capital_de_mas`),
     * se corrigen antes de condonar, así lo exonerado es justo el interés de las
     * cuotas siguientes y el capital cobrado es el del préstamo.
     *
     * @param  array{capital_de_mas: float}  $plan
     */
    private function corregirCapitalDeMas(array $plan): void
    {
        $deMas = (float) $plan['capital_de_mas'];
        if ($deMas <= 0.001) {
            return;
        }

        $ultima = DB::table('credit_installments')->where('credit_id', $this->credit->id)
            ->orderByDesc('num_cuota')->first(['id', 'num_cuota', 'importe_cuota']);
        $nuevo = round((float) $ultima->importe_cuota - $deMas, 2);
        DB::table('credit_installments')->where('id', $ultima->id)->update(['importe_cuota' => $nuevo]);

        Audit::log(sprintf(
            'Cancelación del crédito %d: la cuota %d tenía %s de capital de más que el préstamo (%s a %s)',
            $this->credit->id, $ultima->num_cuota, number_format($deMas, 2),
            number_format((float) $ultima->importe_cuota, 2), number_format($nuevo, 2)
        ), $this->credit);
    }

    private function condonarExcedenteFuturo(): void
    {
        DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('pagado', 0)
            ->whereDate('fecha_vencimiento', '>', $this->fecpag)
            ->whereColumn('importe_excedente', '>', 'excedente_aplicado')
            ->update(['importe_excedente' => DB::raw('excedente_aplicado')]);
    }

    /** Condona el interés que el monto no cubre, desde la última cuota hacia atrás. Devuelve lo condonado. */
    private function condonarInteresFuturo(): float
    {
        $saldoPend = (float) DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->selectRaw('SUM(importe_cuota + importe_interes + importe_excedente - importe_aplicado - interes_aplicado - excedente_aplicado) s')
            ->value('s');
        $descuento = round($saldoPend - (float) $this->monto, 2);
        if ($descuento <= 0.01) {
            return 0.0; // el monto cubre el cronograma completo: nada que condonar
        }

        $porCondonar = $descuento;
        $unpaid = DB::table('credit_installments')
            ->where('credit_id', $this->credit->id)
            ->where('pagado', 0)
            ->orderByDesc('num_cuota')
            ->get(['id', 'importe_interes', 'interes_aplicado']);

        foreach ($unpaid as $ins) {
            if ($porCondonar <= 0.005) {
                break;
            }
            $intPend = max(0, (float) $ins->importe_interes - (float) $ins->interes_aplicado);
            if ($intPend <= 0) {
                continue;
            }
            $rebaja = min($intPend, $porCondonar);
            DB::table('credit_installments')->where('id', $ins->id)
                ->update(['importe_interes' => round((float) $ins->importe_interes - $rebaja, 2)]);
            $porCondonar = round($porCondonar - $rebaja, 2);
        }

        Audit::log(sprintf(
            'Cancelación anticipada del crédito %d: descuento de interés no devengado %s%s',
            $this->credit->id,
            number_format($descuento - max(0, $porCondonar), 2),
            $this->cancelHasta !== null ? " (interés hasta la cuota {$this->cancelHasta})" : ''
        ), $this->credit);

        return round($descuento - max(0, $porCondonar), 2);
    }

    /**
     * Cuota destino para la mora cobrada en ESTE pago.
     *  1. Primera cuota tocada en este pago (origen del atraso de este lote).
     *  2. Fallback: primera cuota vencida pendiente (caso "solo mora, sin pago de capital").
     *  3. Fallback final: primera cuota pendiente cualquiera.
     */
    private function primeraCuotaParaMora(array $touchedThisPayment = [])
    {
        $cid = $this->credit->id;
        $hoy = now()->toDateString();

        if (! empty($touchedThisPayment)) {
            $ins = DB::table('credit_installments')
                ->where('credit_id', $cid)
                ->whereIn('id', $touchedThisPayment)
                ->orderBy('num_cuota')->first();
            if ($ins) {
                return $ins;
            }
        }

        $ins = DB::table('credit_installments')
            ->where('credit_id', $cid)
            ->where('pagado', 0)
            ->whereDate('fecha_vencimiento', '<', $hoy)
            ->orderBy('num_cuota')->first();
        if ($ins) {
            return $ins;
        }

        return DB::table('credit_installments')
            ->where('credit_id', $cid)
            ->where('pagado', 0)
            ->orderBy('num_cuota')->first();
    }

    private function createMoraPayment(string $documento, float $monto, string $detalleSuffix, string $hora, ?string $usuario, ?int $userId, ?int $hqId, string $semodn): Payment
    {
        return Payment::create([
            'credit_id' => $this->credit->id, 'installment_id' => null,
            'modo' => 'CREDITO', 'tipo' => 'MORA', 'documento' => $documento,
            'fecha' => $this->fecpag, 'hora' => $hora, 'monto' => round($monto, 2), 'moneda' => $semodn,
            'detalle' => "Pago : {$this->credit->id} {$detalleSuffix}",
            'asesor' => $this->credit->asesor, 'usuario' => $usuario, 'user_id' => $userId,
            'headquarter_id' => $hqId ?? 1, 'latitud' => $this->latitud, 'longitud' => $this->longitud,
        ]);
    }

    /**
     * Deuda del cronograma a una fecha dada ($al, por defecto hoy): capital e
     * interés pendientes de las cuotas ya vencidas más el prorrateo por los
     * días corridos del período en curso (cuota del período ÷ días del
     * período: semanal 7 / mensual 30 / diario 1). También la misma deuda
     * "redondeada" a la próxima cuota (períodos en curso completos en lugar
     * del prorrateo), la mora a esa fecha y el desglose para las tarjetas.
     */
    private function deudaCalcs(?Carbon $al = null): array
    {
        if (! $this->credit) {
            return ['fecha' => null, 'cuotas_vencidas' => 0, 'cap_vencidas' => 0.0, 'int_vencidas' => 0.0,
                'dias_adic' => 0, 'periodos' => 0, 'cap_dia' => 0.0, 'int_dia' => 0.0, 'periodo_dias' => 0,
                'exc_hoy' => 0.0, 'exc_prox' => 0.0, 'exc_pendiente' => 0.0,
                'cap_hoy' => 0.0, 'int_hoy' => 0.0, 'cap_prox' => 0.0, 'int_prox' => 0.0,
                'mora' => 0.0, 'mora_dias' => 0, 'mora_rate' => 0.0, 'mora_cuotas' => [], 'mora_dias_total' => 0,
                'total_hoy' => 0.0, 'total_prox' => 0.0,
                'cap_pendiente_total' => 0.0, 'saldo_credito' => 0.0,
                'int_cancelar' => 0.0, 'cancelar_cap_int' => 0.0, 'total_cancelar' => 0.0,
                'ultima_venc' => null, 'dias_adelanto' => 0,
                'primera_vencida_num' => null, 'primera_vencida_fecha' => null,
                'proxima_num' => null, 'proxima_fecha' => null];
        }

        $al = $al ?? now();

        $installments = $this->credit->installments;
        $vencidas = $installments->filter(fn ($i) => $i->fecha_vencimiento && $i->fecha_vencimiento->lte($al));

        // Pendiente de cuotas ya vencidas
        $capVenc = $vencidas->sum(fn ($i) => max(0, (float) $i->importe_cuota - (float) $i->importe_aplicado));
        $intVenc = $vencidas->sum(fn ($i) => max(0, (float) $i->importe_interes - (float) $i->interes_aplicado));
        // Excedente de redondeo (cuota uniforme) pendiente de cuotas vencidas
        $excVenc = $vencidas->sum(fn ($i) => max(0, (float) $i->importe_excedente - (float) $i->excedente_aplicado));
        $nVencidas = $vencidas->filter(fn ($i) => ! $i->pagado)->count();

        $capHoy = $capVenc;
        $intHoy = $intVenc;
        $capProx = $capVenc;
        $intProx = $intVenc;
        $excProx = $excVenc;

        $diasAdic = 0;
        $periodos = 0;
        $capDia = 0.0;
        $intDia = 0.0;

        $periodoDias = match ((int) $this->credit->tipo_planilla) {
            1 => 7, 4 => 1, default => 30
        };
        $ultimaVencida = $vencidas->max('fecha_vencimiento');
        if ($ultimaVencida && $periodoDias > 0) {
            $diasAdic = (int) floor($ultimaVencida->copy()->startOfDay()->diffInDays($al->copy()->startOfDay(), false));
            if ($diasAdic > 0) {
                // Con próxima cuota en el cronograma corren capital e interés;
                // con el cronograma agotado (típico mensual 1 cuota atrasado)
                // solo sigue corriendo el interés — el capital no crece.
                $proxima = $installments->first(fn ($i) => $i->fecha_vencimiento && $i->fecha_vencimiento->gt($al));
                $cuotaPeriodo = $proxima ?? $installments->last();
                $capDia = $proxima ? (float) ($cuotaPeriodo->importe_cuota ?? 0) / $periodoDias : 0.0;
                $intDia = (float) ($cuotaPeriodo->importe_interes ?? 0) / $periodoDias;

                $capHoy += round($diasAdic * $capDia, 2);
                $intHoy += round($diasAdic * $intDia, 2);

                // Redondeo a la próxima fecha de pago: períodos en curso completos
                $periodos = (int) ceil($diasAdic / $periodoDias);
                if ($proxima) {
                    $capProx += $periodos * (float) ($cuotaPeriodo->importe_cuota ?? 0);
                    // Cuotas completas adelantadas: incluyen su excedente
                    $excProx += $periodos * (float) ($cuotaPeriodo->importe_excedente ?? 0);
                }
                $intProx += $periodos * (float) ($cuotaPeriodo->importe_interes ?? 0);
            } else {
                $diasAdic = 0;
            }
        }

        // Mora a la fecha simulada. Si es hoy, respeta el override manual
        // (mismo gate de permiso que buildCalcs).
        $moraInfo = $this->moraCalcAt($al);
        $usaManual = $al->isSameDay(now()) && $this->canEditMora()
            && $this->moraManual !== null && $this->moraManual !== ''
            && is_numeric($this->moraManual);
        $mora = $usaManual ? round((float) $this->moraManual, 2) : $moraInfo['mora_calc'];

        $capPendTotal = round($installments->sum('importe_cuota') - $installments->sum('importe_aplicado'), 2);
        // Excedente de redondeo de TODAS las cuotas (vencidas y futuras): "Interés completo"
        // cobra el cronograma entero, también este redondeo (28/10, Antony, crédito 29427).
        $excPendiente = $installments->sum(fn ($i) => max(0, (float) $i->importe_excedente - (float) $i->excedente_aplicado));
        $saldoCredito = round(
            $installments->sum('importe_cuota') + $installments->sum('importe_interes')
            - $installments->sum('importe_aplicado') - $installments->sum('interes_aplicado'), 2
        );

        $ultimaVenc = $installments->max('fecha_vencimiento');
        $ultimaVenc = $ultimaVenc ? Carbon::parse($ultimaVenc) : null;

        // Referencias para los disclaimers de las tarjetas
        $primeraVencida = $vencidas->first(fn ($i) => ! $i->pagado);
        $proximaCuota = $installments->first(fn ($i) => $i->fecha_vencimiento && $i->fecha_vencimiento->gt($al));

        // El capital adeudado nunca excede el capital pendiente del cronograma
        $capHoy = min($capHoy, $capPendTotal);
        $capProx = min($capProx, $capPendTotal);

        // Interés para cancelar: topado al interés pendiente del cronograma.
        // Pasada la última cuota el interés corrido (int_hoy) sigue creciendo
        // por día, pero esa demora se cobra vía mora; sin el tope, el gate del
        // switch Cancelado exigiría más que el saldo pagable y sería imposible
        // de habilitar.
        $intCancelar = min($intHoy, max(0, $saldoCredito - $capPendTotal));

        return [
            'fecha' => $al->format('Y-m-d'),
            'cuotas_vencidas' => $nVencidas,
            'cap_vencidas' => round($capVenc, 2),
            'int_vencidas' => round($intVenc, 2),
            'dias_adic' => $diasAdic,
            'periodos' => $periodos,
            'cap_dia' => round($capDia, 2),
            'int_dia' => round($intDia, 2),
            'periodo_dias' => $periodoDias,
            'cap_hoy' => round($capHoy, 2),
            'int_hoy' => round($intHoy, 2),
            'cap_prox' => round($capProx, 2),
            'int_prox' => round($intProx, 2),
            'exc_hoy' => round($excVenc, 2),
            'exc_prox' => round($excProx, 2),
            'exc_pendiente' => round($excPendiente, 2),
            'mora' => $mora,
            'mora_dias' => $moraInfo['dias_final'],
            'mora_rate' => $moraInfo['mora_rate'],
            'mora_cuotas' => $moraInfo['cuotas'],
            'mora_dias_total' => $moraInfo['dias_total'],
            'total_hoy' => round($capHoy + $intHoy + $excVenc + $mora, 2),
            'total_prox' => round($capProx + $intProx + $excProx + $mora, 2),
            'cap_pendiente_total' => $capPendTotal,
            'saldo_credito' => $saldoCredito,
            // Cancelar crédito: todo el capital pendiente + interés corrido A LA
            // FECHA (no el interés futuro del cronograma, y topado al pendiente
            // del cronograma) + excedente de cuotas ya vencidas (el de futuras
            // se condona al cancelar). Mora aparte.
            'int_cancelar' => round($intCancelar, 2),
            'cancelar_cap_int' => round($capPendTotal + $intCancelar + $excVenc, 2),
            'total_cancelar' => round($capPendTotal + $intCancelar + $excVenc + $mora, 2),
            // Adelanto vs la última cuota del cronograma (para el disclaimer
            // del descuento de interés al cancelar antes de tiempo)
            'ultima_venc' => $ultimaVenc?->format('Y-m-d'),
            'dias_adelanto' => $ultimaVenc ? max(0, (int) floor($al->diffInDays($ultimaVenc, false))) : 0,
            // Referencias de periodo/cuota para los disclaimers
            'primera_vencida_num' => $primeraVencida?->num_cuota,
            'primera_vencida_fecha' => $primeraVencida?->fecha_vencimiento?->format('Y-m-d'),
            'proxima_num' => $proximaCuota?->num_cuota,
            'proxima_fecha' => $proximaCuota?->fecha_vencimiento?->format('Y-m-d'),
        ];
    }

    /**
     * Botón "Usar monto" de las tarjetas de escenario: llena el Monto a Pagar
     * (solo capital + interés; la mora se cobra aparte, como siempre) y
     * dispara el mismo hook que al tipearlo (precarga de mora editable).
     */
    public function usarMonto(float $monto): void
    {
        $saldo = (float) $this->buildCalcs()['saldo_pendiente'];
        $this->monto = number_format(min(round($monto, 2), $saldo), 2, '.', '');
        $this->updatedMonto();

        // 26/09: el botón queda lejos del campo y los usuarios nuevos no veían
        // que ya se llenó: el navegador lleva la vista al Monto a Pagar, le da
        // el foco y lo resalta un momento (ver x-on:monto-usado en la vista).
        $this->dispatch('monto-usado', monto: $this->monto);
    }

    /**
     * 04/12/2026 (Antony, #29331: "si cambio el monto a pagar o hago otra acción, el cronograma cambia su orden"):
     * en cada acción Livewire vuelve a cargar el crédito sin sus cuotas, y al pedirlas se cargaban SIN el orden con
     * que se cargaron al entrar: MySQL las devuelve como le conviene (en el 29331, de la 15 a la 48 y después de la 1
     * a la 14). Además de la tabla, eso movía el first()/last() de deudaCalcs(). Se cargan (u ordenan, si ya están)
     * por número de cuota al despertar el componente y antes de pintar.
     */
    public function hydrate(): void
    {
        $this->ordenarCuotas();
    }

    private function ordenarCuotas(): void
    {
        if ($this->credit === null) {
            return;
        }

        $this->credit->setRelation('installments', $this->credit->relationLoaded('installments')
            ? $this->credit->installments->sortBy([['num_cuota', 'asc'], ['id', 'asc']])->values()
            : $this->credit->installments()->orderBy('num_cuota')->orderBy('id')->get());
    }

    public function render()
    {
        $this->ordenarCuotas();

        // Límite inferior del simulador: la fecha del último pago registrado.
        // Desde ahí los aplicados de las cuotas no han cambiado, así que el
        // cálculo hacia atrás es exacto; antes de esa fecha mezclaría el
        // estado actual con una fecha en la que la deuda era otra.
        $fecsimMin = null;
        if ($this->credit) {
            $fecsimMin = Payment::where('credit_id', $this->credit->id)->max('fecha')
                ?: $this->credit->fecha_prestamo;
        }
        $fecsimMin = $fecsimMin ? Carbon::parse($fecsimMin)->format('Y-m-d') : now()->format('Y-m-d');

        $alSim = null;
        if ($this->fecsim) {
            try {
                $alSim = Carbon::parse($this->fecsim);
                // Clamp servidor: el atributo min del input es solo front
                if ($alSim->lt(Carbon::parse($fecsimMin))) {
                    $alSim = Carbon::parse($fecsimMin);
                }
            } catch (\Exception) {
                $alSim = null;
            }
        }

        // 17/09: el reparto de la mora se calcula UNA vez por render y alimenta
        // tres cosas: las celdas (su parte por cuota), la exonerada en rojo
        // (que resta esa parte) y el tooltip de la fila Totales.
        $reparto = $this->credit ? MoraPagada::porCuota($this->credit) : [];
        $moraCelda = $this->credit ? MoraPagada::mostradaPorCuota($this->credit, $reparto) : [];
        // 04/12 (Antony): de esa mora, la ACUMULADA va marcada en ámbar, como en /credits/{id}/schedule.
        $recibosMoraAcum = $this->credit ? RecibosCuota::moraAcumuladaPorCuota($this->credit) : [];
        $moraAcum = $this->credit ? MoraPagada::acumulada($this->credit, $moraCelda, $recibosMoraAcum) : ['por_cuota' => [], 'sin_cuota' => 0.0];
        $dHoy = $this->deudaCalcs();

        return view('livewire.payments.create', [
            'calcs' => $this->buildCalcs(),
            'sim' => $this->deudaCalcs($alSim),    // a la fecha simulada: tarjetas
            // Gate del switch Cancelado: capital + interés a la fecha, o el
            // cronograma entero con "Interés completo" (30/09).
            'cancelarHoy' => $this->necesarioParaCancelar(),
            'cancelarTodo' => round((float) $dHoy['saldo_credito'] + (float) $dHoy['exc_pendiente'], 2),
            'fecsimMin' => $fecsimMin,
            'moraExon' => $this->credit ? MoraExonerada::porCuota($this->credit, $moraCelda) : [],
            'recibos' => $this->recibosPorCuota(),
            // 20/11 (Antony, 29404): el recibo de la mora acumulada cobrada aparte, en la fila de su cuota.
            'recibosMoraAcum' => $recibosMoraAcum,
            'moraAcum' => $moraAcum,
            // 17/10 (Antony): mismo desglose por abonos que /credits/{id}/schedule debajo
            // de cada cuota pagada o amortizada en varias veces (clase compartida).
            'abonos' => $this->credit ? AbonosPorCuota::porCredito($this->credit) : [],
            'moraPagadaCuotas' => $reparto,
            // La celda de cada cuota muestra SU parte del reparto (antes pintaba
            // importe_mora, que carga todo el cobro en la primera cuota).
            'moraCelda' => $moraCelda,
        ]);
    }

    /**
     * Desglose de la mora pagada por cuota — lógica compartida con
     * /credits/{id}/schedule en App\Support\MoraPagada.
     *
     * @return array<int, list<array{num:int, monto:float, dias:?int}>> por installment_id
     */
    /**
     * Links del recibo por cuota — lógica compartida con
     * /credits/{id}/schedule en App\Support\RecibosCuota.
     *
     * @return array<int, array{wa: ?string, pdf: string, ver: string}> por installment_id
     */
    private function recibosPorCuota(): array
    {
        return $this->credit ? RecibosCuota::porCuota($this->credit) : [];
    }
}
