<?php

namespace App\Console\Commands;

use App\Console\Commands\Concerns\EnlazaLibroDeCaja;
use App\Models\CajaGpsArqueo;
use App\Models\CajaGpsCuentaPorCobrar;
use App\Models\CajaGpsEntrega;
use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use App\Support\Audit;
use App\Support\CajaGps\BalanceDelAnio;
use App\Support\CajaGps\LibroDeCajaGps;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Carga en la caja propia del GPS el Excel con el que se llevaba a mano («GPS. Ingreso Egreso», un
 * libro por año): los renglones de cada mes, los equipos del control de recargas con lo recargado
 * por mes, el arqueo de caja chica con sus entregas de efectivo y las cuentas por cobrar
 * (18/12/2026, Antony: «este es su Excel»).
 *
 * Solo escribe en las tablas de la caja del GPS. De clientes y préstamos solo lee, para enlazar el
 * renglón cuando el código del préstamo y el expediente del cliente coinciden con lo que dice el
 * libro; si no coinciden, el renglón queda con sus datos escritos y sin enlace.
 *
 * Volver a cargar el mismo archivo no duplica: cada renglón y cada equipo llevan una huella de su
 * contenido y el que ya está se salta; de un equipo que ya está solo entran las recargas de los
 * meses que todavía no tiene (nunca se pisa una recarga ya anotada). Un renglón que cambie después
 * en el Excel sí entraría como nuevo: el libro se carga cuando dejen de usarlo.
 *
 * Uso:
 *   php artisan caja-gps:cargar-excel "ruta/al/libro.xlsx" --dry-run
 *   php artisan caja-gps:cargar-excel "ruta/al/libro.xlsx"
 */
class CajaGpsCargarExcel extends Command
{
    use EnlazaLibroDeCaja;

    protected $signature = 'caja-gps:cargar-excel
        {archivo : Ruta del Excel de la caja del GPS}
        {--anio= : Año del libro (si no se indica, el de la mayoría de sus fechas)}
        {--dry-run : Lee y muestra qué cargaría, sin guardar nada}';

    protected $description = 'Carga en la caja del GPS el Excel «GPS. Ingreso Egreso» (renglones, equipos, recargas, arqueo y cuentas por cobrar)';

    public function handle(): int
    {
        ini_set('memory_limit', '1G');

        $archivo = (string) $this->argument('archivo');
        if (! is_file($archivo)) {
            $this->error("No se encontró el archivo: {$archivo}");

            return self::FAILURE;
        }

        try {
            $libro = new LibroDeCajaGps($archivo, $this->option('anio') ? (int) $this->option('anio') : null);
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

        $cuenta = [
            'nuevos' => 0, 'ya_estaban' => 0, 'con_prestamo' => 0, 'con_cliente' => 0,
            'equipos' => 0, 'equipos_ya_estaban' => 0, 'recargas' => 0,
            'entregas' => 0, 'cuentas' => 0, 'arqueo' => 'sin arqueo en el libro',
        ];

        DB::beginTransaction();
        try {
            $this->cargarRenglones($libro, $cuenta);
            $this->cargarEquipos($libro, $cuenta);
            $this->cargarArqueo($libro, $cuenta);

            if (! $enSeco && $cuenta['nuevos'] + $cuenta['equipos'] + $cuenta['recargas'] + $cuenta['entregas'] + $cuenta['cuentas'] > 0) {
                Audit::log("Cargó el Excel de la caja del GPS {$libro->anio()}: {$cuenta['nuevos']} renglones, {$cuenta['equipos']} equipos y {$cuenta['recargas']} recargas");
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
        $this->line("Enlazados a su préstamo: {$cuenta['con_prestamo']} · solo al cliente: {$cuenta['con_cliente']}");
        $this->line("Equipos nuevos: {$cuenta['equipos']} · ya estaban: {$cuenta['equipos_ya_estaban']} · recargas nuevas: {$cuenta['recargas']}");
        $this->line("Entregas de efectivo nuevas: {$cuenta['entregas']} · cuentas por cobrar nuevas: {$cuenta['cuentas']} · arqueo: {$cuenta['arqueo']}");

        foreach ($libro->notas() as $nota) {
            $this->line("  · {$nota['hoja']} fila {$nota['fila']}: {$nota['nota']}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int|string>  $cuenta
     */
    private function cargarRenglones(LibroDeCajaGps $libro, array &$cuenta): void
    {
        $repetidos = [];

        foreach ($libro->renglones() as $renglon) {
            $huella = sha1(implode('|', [
                $renglon['mes'], $renglon['fecha'], $renglon['descripcion'], $renglon['placa'], $renglon['codigo'],
                $renglon['cliente_nombre'], $renglon['monto_prestamo'], $renglon['ingreso'],
                $renglon['egreso_ruhavik'], $renglon['egreso_penalidad'],
            ]));
            $repetidos[$huella] = ($repetidos[$huella] ?? 0) + 1;
            $referencia = sprintf('%d-%02d-%s-%d', $libro->anio(), $renglon['mes'], substr($huella, 0, 24), $repetidos[$huella]);

            if (CajaGpsMovimiento::where('excel_ref', $referencia)->exists()) {
                $cuenta['ya_estaban']++;

                continue;
            }

            [$clienteId, $creditoId] = $this->enlace($renglon);

            $movimiento = new CajaGpsMovimiento([
                'fecha' => $renglon['fecha'],
                'periodo' => Carbon::create($libro->anio(), $renglon['mes'], 1)->toDateString(),
                'descripcion' => $renglon['descripcion'],
                'placa' => $renglon['placa'],
                'client_id' => $clienteId,
                'credit_id' => $creditoId,
                'expediente' => $renglon['expediente'],
                'codigo' => $renglon['codigo'],
                'cliente_nombre' => $renglon['cliente_nombre'],
                'monto_prestamo' => $renglon['monto_prestamo'],
                'ingreso' => $renglon['ingreso'],
                'forma_pago' => $renglon['forma_pago'],
                'egreso_ruhavik' => $renglon['egreso_ruhavik'],
                'egreso_penalidad' => $renglon['egreso_penalidad'],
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
        }
    }

    /**
     * Los equipos del control de recargas y lo recargado a cada uno por mes.
     *
     * @param  array<string, int|string>  $cuenta
     */
    private function cargarEquipos(LibroDeCajaGps $libro, array &$cuenta): void
    {
        $repetidos = [];

        foreach ($libro->equipos() as $fila) {
            $huella = sha1(implode('|', [$fila['modalidad'], $fila['placa'], $fila['fecha_instalacion'], $fila['numero']]));
            $repetidos[$huella] = ($repetidos[$huella] ?? 0) + 1;
            $referencia = sprintf('eq-%d-%s-%d', $libro->anio(), substr($huella, 0, 24), $repetidos[$huella]);

            $equipo = CajaGpsEquipo::where('excel_ref', $referencia)->first();
            if ($equipo === null) {
                [$clienteId] = $this->enlace(['codigo' => null, 'expediente' => $fila['expediente']]);

                $equipo = new CajaGpsEquipo([
                    'placa' => $fila['placa'],
                    'expediente' => $fila['expediente'],
                    'client_id' => $clienteId,
                    'fecha_instalacion' => $fila['fecha_instalacion'],
                    'operador' => $fila['operador'],
                    'numero' => $fila['numero'],
                    'modalidad' => $fila['modalidad'],
                    'activo' => $fila['activo'],
                    'cuenta_en_caja' => $fila['cuenta_en_caja'],
                    'excel_ref' => $referencia,
                ]);
                $equipo->sinAuditoriaAutomatica(fn () => $equipo->save());
                $cuenta['equipos']++;
            } else {
                $cuenta['equipos_ya_estaban']++;
            }

            $yaAnotados = $equipo->recargas()->pluck('periodo')->map(fn ($periodo): string => Carbon::parse($periodo)->toDateString())->all();
            foreach ($fila['recargas'] as $mes => $monto) {
                $periodo = Carbon::create($libro->anio(), $mes, 1)->toDateString();
                if (in_array($periodo, $yaAnotados, true)) {
                    continue;
                }
                $recarga = new CajaGpsRecarga(['equipo_id' => $equipo->id, 'periodo' => $periodo, 'monto' => $monto]);
                $recarga->sinAuditoriaAutomatica(fn () => $recarga->save());
                $cuenta['recargas']++;
            }
        }
    }

    /**
     * El arqueo del año (solo si todavía no hay uno), las entregas de efectivo y las cuentas por cobrar.
     *
     * @param  array<string, int|string>  $cuenta
     */
    private function cargarArqueo(LibroDeCajaGps $libro, array &$cuenta): void
    {
        $arqueo = $libro->arqueo();
        if ($arqueo !== null) {
            if (CajaGpsArqueo::where('anio', $libro->anio())->exists()) {
                $cuenta['arqueo'] = 'ya había uno de ese año; no se cambia';
            } else {
                $nuevo = new CajaGpsArqueo(['anio' => $libro->anio()] + $arqueo);
                $nuevo->sinAuditoriaAutomatica(fn () => $nuevo->save());
                $cuenta['arqueo'] = 'cargado';
            }
        }

        $repetidas = [];
        foreach ($libro->entregas() as $fila) {
            $huella = sha1(implode('|', $fila));
            $repetidas[$huella] = ($repetidas[$huella] ?? 0) + 1;
            $referencia = sprintf('ent-%d-%s-%d', $libro->anio(), substr($huella, 0, 24), $repetidas[$huella]);
            if (CajaGpsEntrega::where('excel_ref', $referencia)->exists()) {
                continue;
            }
            $entrega = new CajaGpsEntrega(['anio' => $libro->anio(), 'excel_ref' => $referencia] + $fila);
            $entrega->sinAuditoriaAutomatica(fn () => $entrega->save());
            $cuenta['entregas']++;
        }

        $repetidas = [];
        foreach ($libro->cuentasPorCobrar() as $fila) {
            $huella = sha1(implode('|', $fila));
            $repetidas[$huella] = ($repetidas[$huella] ?? 0) + 1;
            $referencia = sprintf('cxc-%d-%s-%d', $libro->anio(), substr($huella, 0, 24), $repetidas[$huella]);
            if (CajaGpsCuentaPorCobrar::where('excel_ref', $referencia)->exists()) {
                continue;
            }
            $cuentaPorCobrar = new CajaGpsCuentaPorCobrar(['anio' => $libro->anio(), 'excel_ref' => $referencia] + $fila);
            $cuentaPorCobrar->sinAuditoriaAutomatica(fn () => $cuentaPorCobrar->save());
            $cuenta['cuentas']++;
        }
    }

    /** Lo cargado en el sistema, mes a mes, contra lo que dice la hoja «Balance» del libro. */
    private function mostrarCotejo(LibroDeCajaGps $libro): void
    {
        $delLibro = $libro->balanceDelLibro();
        $filas = [];
        $difiere = false;

        foreach (BalanceDelAnio::de($libro->anio())['meses'] as $delMes) {
            $fila = [$delMes['nombre']];
            foreach (['ingreso', 'ruhavik', 'recarga'] as $clave) {
                $enLibro = $delLibro[$delMes['mes']][$clave] ?? null;
                $igual = $enLibro !== null && abs($delMes[$clave] - $enLibro) < 0.01;
                $difiere = $difiere || ($enLibro !== null && ! $igual);
                $fila[] = number_format($delMes[$clave], 2).($enLibro === null || $igual ? '' : ' ≠ '.number_format($enLibro, 2));
            }
            $filas[] = $fila;
        }

        $this->newLine();
        $this->table(['Mes', 'Ingreso', 'Egreso Ruhavik', 'Egreso Recarga'], $filas);
        $this->line($difiere
            ? 'Donde sale «≠», a la derecha va lo que dice la hoja Balance del libro: el sistema suma todo lo cargado en el mes.'
            : 'Los tres totales de cada mes son los de la hoja Balance del libro.');
    }
}
