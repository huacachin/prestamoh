<?php

namespace App\Console\Commands;

use App\Models\AreaLegalArqueo;
use App\Models\AreaLegalCuentaPorCobrar;
use App\Models\AreaLegalMovimiento;
use App\Models\Client;
use App\Models\Credit;
use App\Models\SigmAviso;
use App\Models\User;
use App\Support\AreaLegal\LibroDeCaja;
use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Carga en la caja propia del Área Legal el Excel con el que el área la llevaba a mano («Leg. Ase.
 * Ingreso Egreso», un libro por año): los renglones de cada mes, el arqueo de caja chica y las
 * cuentas por cobrar (18/12/2026, Antony: «hay que poblar el sistema con la info del Excel»).
 *
 * Solo escribe en las tres tablas de la caja legal. De clientes, préstamos y registros SIGM solo
 * lee, para enlazar el renglón cuando el código del préstamo y el expediente del cliente coinciden
 * con lo que dice el libro; si no coinciden, el renglón queda con sus datos escritos y sin enlace.
 *
 * Volver a cargar el mismo archivo no duplica: cada renglón lleva una huella de su contenido (mes,
 * fecha, descripción, cliente, formularios y montos) y el que ya está se salta. Un renglón que el
 * área cambie después en el Excel sí entraría como nuevo: el libro se carga cuando dejen de usarlo.
 *
 * Uso:
 *   php artisan area-legal:cargar-excel "ruta/al/libro.xlsx" --dry-run
 *   php artisan area-legal:cargar-excel "ruta/al/libro.xlsx"
 */
class AreaLegalCargarExcel extends Command
{
    protected $signature = 'area-legal:cargar-excel
        {archivo : Ruta del Excel «Leg. Ase. Ingreso Egreso» del año}
        {--anio= : Año del libro (por defecto, el de la mayoría de sus fechas)}
        {--dry-run : Lee y coteja sin guardar nada}';

    protected $description = 'Carga en la caja del Área Legal el Excel anual del área (renglones por mes, arqueo y cuentas por cobrar)';

    /** @var array<string, ?int> */
    private array $usuarios = [];

    /** @var list<string> */
    private array $avisos = [];

    public function handle(): int
    {
        ini_set('memory_limit', '1G');

        $archivo = (string) $this->argument('archivo');
        if (! is_file($archivo)) {
            $this->error("No se encontró el archivo: {$archivo}");

            return self::FAILURE;
        }

        try {
            $libro = new LibroDeCaja($archivo, $this->option('anio') ? (int) $this->option('anio') : null);
        } catch (Throwable $e) {
            $this->error('No se pudo leer el Excel: '.$e->getMessage());

            return self::FAILURE;
        }
        if ($libro->renglones() === []) {
            $this->error('El libro no trae ningún renglón en sus hojas mensuales.');

            return self::FAILURE;
        }

        $enSeco = (bool) $this->option('dry-run');
        if ($enSeco) {
            $this->warn('Prueba en seco: no se guarda nada.');
        }

        $cuenta = ['nuevos' => 0, 'ya_estaban' => 0, 'con_prestamo' => 0, 'con_cliente' => 0, 'con_sigm' => 0, 'cuentas' => 0, 'arqueo' => 'sin arqueo en el libro'];

        DB::beginTransaction();
        try {
            $this->cargarRenglones($libro, $cuenta);
            $this->cargarArqueo($libro, $cuenta);

            if (! $enSeco && $cuenta['nuevos'] + $cuenta['cuentas'] > 0) {
                Audit::log("Cargó el Excel de la caja del Área Legal {$libro->anio()}: {$cuenta['nuevos']} renglones y {$cuenta['cuentas']} cuentas por cobrar");
            }
            $this->mostrarCotejo($libro);
            $enSeco ? DB::rollBack() : DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();
            $this->error('La carga se deshizo completa: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("Año {$libro->anio()} — renglones nuevos: {$cuenta['nuevos']} · ya estaban: {$cuenta['ya_estaban']}");
        $this->line("Enlazados a su préstamo: {$cuenta['con_prestamo']} · solo al cliente: {$cuenta['con_cliente']} · a su registro SIGM: {$cuenta['con_sigm']}");
        $this->line("Cuentas por cobrar nuevas: {$cuenta['cuentas']} · arqueo: {$cuenta['arqueo']}");

        foreach ($libro->notas() as $nota) {
            $this->line("  · {$nota['hoja']} fila {$nota['fila']}: {$nota['nota']}");
        }
        foreach ($this->avisos as $aviso) {
            $this->line("  · {$aviso}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int|string>  $cuenta
     */
    private function cargarRenglones(LibroDeCaja $libro, array &$cuenta): void
    {
        $repetidos = [];

        foreach ($libro->renglones() as $renglon) {
            $huella = sha1(implode('|', [
                $renglon['mes'], $renglon['fecha'], $renglon['descripcion'], $renglon['placa'], $renglon['sigm_constitucion'],
                $renglon['sigm_cancelacion'], $renglon['codigo'], $renglon['cliente_nombre'], $renglon['monto_prestamo'],
                $renglon['ingreso'], $renglon['egreso_sigm'], $renglon['egreso_notaria'], $renglon['egreso_otros'],
            ]));
            $repetidos[$huella] = ($repetidos[$huella] ?? 0) + 1;
            $referencia = sprintf('%d-%02d-%s-%d', $libro->anio(), $renglon['mes'], substr($huella, 0, 24), $repetidos[$huella]);

            if (AreaLegalMovimiento::where('excel_ref', $referencia)->exists()) {
                $cuenta['ya_estaban']++;

                continue;
            }

            [$clienteId, $creditoId] = $this->enlace($renglon);
            $avisoId = $this->registroSigm($renglon);

            $movimiento = new AreaLegalMovimiento([
                'fecha' => $renglon['fecha'],
                'periodo' => Carbon::create($libro->anio(), $renglon['mes'], 1)->toDateString(),
                'tipo' => $renglon['tipo'],
                'descripcion' => $renglon['descripcion'],
                'placa' => $renglon['placa'],
                'sigm_constitucion' => $renglon['sigm_constitucion'],
                'sigm_cancelacion' => $renglon['sigm_cancelacion'],
                'client_id' => $clienteId,
                'credit_id' => $creditoId,
                'expediente' => $renglon['expediente'],
                'codigo' => $renglon['codigo'],
                'cliente_nombre' => $renglon['cliente_nombre'],
                'monto_prestamo' => $renglon['monto_prestamo'],
                'ingreso' => $renglon['ingreso'],
                'forma_pago' => $renglon['forma_pago'],
                'egreso_sigm' => $renglon['egreso_sigm'],
                'egreso_notaria' => $renglon['egreso_notaria'],
                'egreso_otros' => $renglon['egreso_otros'],
                'sigm_aviso_id' => $avisoId,
                'usuario' => $renglon['usuario'],
                'registrado_por' => $this->usuario($renglon['usuario']),
                'origen' => 'excel',
                'excel_ref' => $referencia,
            ]);
            // Sin la fila de auditoría por renglón: la carga deja una sola, con el total.
            $movimiento->sinAuditoriaAutomatica(fn () => $movimiento->save());

            $cuenta['nuevos']++;
            if ($creditoId !== null) {
                $cuenta['con_prestamo']++;
            } elseif ($clienteId !== null) {
                $cuenta['con_cliente']++;
            }
            if ($avisoId !== null) {
                $cuenta['con_sigm']++;
            }
        }
    }

    /**
     * Cliente y préstamo del sistema a los que apunta el renglón, solo cuando lo que dice el libro
     * coincide: el código es un préstamo cuyo cliente tiene ese expediente (un código se reutiliza
     * cuando su préstamo se elimina, y sin el expediente podría ser el de otra persona).
     *
     * @param  array<string, mixed>  $renglon
     * @return array{0: ?int, 1: ?int}
     */
    private function enlace(array $renglon): array
    {
        $codigo = $renglon['codigo'];
        $expediente = $renglon['expediente'];

        if ($codigo !== null && ctype_digit($codigo)) {
            $credito = Credit::query()->with('client:id,expediente')->find((int) $codigo, ['id', 'client_id']);
            if ($credito !== null && ($expediente === null || (string) $credito->client?->expediente === $expediente)) {
                return [(int) $credito->client_id, (int) $credito->id];
            }
        }
        if ($expediente !== null && ctype_digit($expediente)) {
            $clientes = Client::query()->titulares()->where('expediente', (int) $expediente)->limit(2)->pluck('id');
            if ($clientes->count() === 1) {
                return [(int) $clientes->first(), null];
            }
        }

        return [null, null];
    }

    /**
     * El registro SIGM del sistema (pestaña Documentos) al que corresponde una constitución del libro,
     * para que no vuelva a salir como pendiente de cobrar: el del mismo N° de formulario y, si ese
     * número no está o ya lo tiene otro renglón (en el libro hay números repetidos por error), el
     * registro que aún no tiene renglón del mismo préstamo.
     *
     * @param  array<string, mixed>  $renglon
     */
    private function registroSigm(array $renglon): ?int
    {
        if ($renglon['tipo'] !== 'constitucion') {
            return null;
        }
        $libres = fn () => SigmAviso::query()
            ->where('tipo', 'constitucion')->where('estado', '!=', 'anulado')
            ->whereNotIn('id', AreaLegalMovimiento::query()->whereNotNull('sigm_aviso_id')->select('sigm_aviso_id'));
        $formulario = $renglon['sigm_constitucion'];
        $donde = "{$renglon['hoja']} fila {$renglon['fila']}";

        if ($formulario !== null) {
            $aviso = $libres()->where('nro_formulario', $formulario)->first();
            if ($aviso !== null) {
                return (int) $aviso->id;
            }
        }
        if ($renglon['codigo'] !== null && ctype_digit($renglon['codigo'])) {
            $aviso = $libres()->whereHas('garantia', fn ($garantia) => $garantia->where('credit_id', (int) $renglon['codigo']))->first();
            if ($aviso !== null) {
                $this->avisos[] = "{$donde}: enlazado por su préstamo ({$renglon['codigo']}); el formulario del Excel es ".($formulario ?? '—')." y el del sistema, {$aviso->nro_formulario}.";

                return (int) $aviso->id;
            }
        }

        return null;
    }

    /** Usuario del sistema que corresponde a la columna USUA. («Ana P.»), si hay uno solo con ese nombre. */
    private function usuario(?string $texto): ?int
    {
        if ($texto === null) {
            return null;
        }
        if (! array_key_exists($texto, $this->usuarios)) {
            $nombre = trim((string) preg_replace('/\s+\S\.?$/u', '', $texto));
            $hallados = $nombre === '' ? collect() : User::query()->where('name', 'like', "%{$nombre}%")->limit(2)->pluck('id');
            $this->usuarios[$texto] = $hallados->count() === 1 ? (int) $hallados->first() : null;
        }

        return $this->usuarios[$texto];
    }

    /**
     * @param  array<string, int|string>  $cuenta
     */
    private function cargarArqueo(LibroDeCaja $libro, array &$cuenta): void
    {
        $arqueo = $libro->arqueo();
        if ($arqueo !== null) {
            if (AreaLegalArqueo::where('anio', $libro->anio())->exists()) {
                $cuenta['arqueo'] = 'ya había uno de ese año; no se cambia';
            } else {
                $nuevo = new AreaLegalArqueo(['anio' => $libro->anio()] + $arqueo);
                $nuevo->sinAuditoriaAutomatica(fn () => $nuevo->save());
                $cuenta['arqueo'] = 'cargado';
            }
        }

        $repetidas = [];
        foreach ($libro->cuentasPorCobrar() as $fila) {
            $huella = sha1(implode('|', $fila));
            $repetidas[$huella] = ($repetidas[$huella] ?? 0) + 1;
            $referencia = sprintf('cxc-%d-%s-%d', $libro->anio(), substr($huella, 0, 24), $repetidas[$huella]);
            if (AreaLegalCuentaPorCobrar::where('excel_ref', $referencia)->exists()) {
                continue;
            }
            $cuentaPorCobrar = new AreaLegalCuentaPorCobrar(['anio' => $libro->anio(), 'excel_ref' => $referencia] + $fila);
            $cuentaPorCobrar->sinAuditoriaAutomatica(fn () => $cuentaPorCobrar->save());
            $cuenta['cuentas']++;
        }
    }

    /** Lo cargado en el sistema, mes a mes, contra lo que dice la hoja «Balance» del libro. */
    private function mostrarCotejo(LibroDeCaja $libro): void
    {
        $delLibro = $libro->balanceDelLibro();
        $filas = [];
        $difiere = false;

        for ($mes = 1; $mes <= 12; $mes++) {
            $delMes = AreaLegalMovimiento::query()->delMes($libro->anio(), $mes);
            $sistema = [
                'ingreso' => (float) (clone $delMes)->sum('ingreso'),
                'egreso' => (float) (clone $delMes)->sum(DB::raw('egreso_sigm + egreso_notaria + egreso_otros')),
                'garantias' => (float) (clone $delMes)->where('tipo', 'constitucion')->sum('monto_prestamo'),
                'cancelados' => (float) (clone $delMes)->where('tipo', 'cancelacion')->sum('monto_prestamo'),
            ];
            $fila = [Carbon::create($libro->anio(), $mes, 1)->locale('es')->translatedFormat('F')];
            foreach ($sistema as $clave => $valor) {
                $enLibro = $delLibro[$mes][$clave] ?? null;
                $igual = $enLibro !== null && abs($valor - $enLibro) < 0.01;
                $difiere = $difiere || ($enLibro !== null && ! $igual);
                $fila[] = number_format($valor, 2).($enLibro === null || $igual ? '' : ' ≠ '.number_format($enLibro, 2));
            }
            $filas[] = $fila;
        }

        $this->newLine();
        $this->table(['Mes', 'Ingreso', 'Egreso', 'Garantías', 'Cancelados'], $filas);
        $this->line($difiere
            ? 'Donde sale «≠», a la derecha va lo que dice la hoja Balance del libro: el sistema suma todos los renglones del mes.'
            : 'Los cuatro totales de cada mes son los de la hoja Balance del libro.');
    }
}
