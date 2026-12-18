<?php

namespace Tests\Feature\CajaGps;

use App\Models\CajaGpsArqueo;
use App\Models\CajaGpsCuentaPorCobrar;
use App\Models\CajaGpsEntrega;
use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use App\Models\Client;
use App\Models\Credit;
use App\Models\User;
use App\Support\CajaGps\LibroDeCajaGps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as FechaExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\Feature\AreaLegal\ConDatosDelSistema;
use Tests\TestCase;

/**
 * 18/12/2026 (Antony): «este es su Excel». El comando caja-gps:cargar-excel lee el libro anual con el
 * que se llevaba la caja del GPS —una hoja por mes que arrastra los equipos de los meses anteriores,
 * las hojas «Recarga» y «Semanal» con el control de recargas de SIM, y la hoja «Balance» con el
 * arqueo, las entregas de efectivo y las cuentas por cobrar— y lo deja en la caja del GPS, sin
 * escribir nada en el sistema de préstamos.
 */
class CargarExcelTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private string $archivo;

    private Credit $deRosa;

    private Credit $deOtro;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 10:00:00');
        $this->deRosa = $this->prestamo('9921', 'GPS111', 5000);
        $this->deOtro = $this->prestamo('9922', 'GPS222', 30000);
        $this->archivo = tempnam(sys_get_temp_dir(), 'caja-gps-').'.xlsx';
        $this->libro()->save($this->archivo);
    }

    protected function tearDown(): void
    {
        @unlink($this->archivo);
        @unlink(substr($this->archivo, 0, -5));
        parent::tearDown();
    }

    /**
     * Un libro chico con la forma del real: «Enero», «Febrero » (que arrastra el equipo de enero y
     * trae el espacio al final de su nombre), «Recarga», «Semanal» y «Balance ».
     */
    private function libro(): Xlsx
    {
        $libro = new Spreadsheet;
        $dia = fn (string $fecha): float => (float) FechaExcel::PHPToExcel(Carbon::parse($fecha)->startOfDay());
        $escribir = function (string $titulo, array $filas) use ($libro): void {
            $hoja = $libro->createSheet()->setTitle($titulo);
            foreach ($filas as $numero => $celdas) {
                foreach ($celdas as $columna => $valor) {
                    $hoja->setCellValue($columna.$numero, $valor);
                }
            }
        };
        $cabecera = [
            2 => ['B' => 'N°', 'E' => 'FECHA', 'F' => 'USUA.', 'G' => 'PLACA', 'H' => 'DESCRIPCION', 'I' => 'CLIENTE', 'M' => 'INGRESO', 'O' => 'EGRESO'],
            3 => ['I' => 'Exp.', 'J' => 'Cod.', 'K' => 'NOMBRE', 'L' => 'Crédito', 'M' => 'Gps', 'N' => 'For. de pag.', 'O' => 'Ruhavik', 'P' => 'Penalidad', 'Q' => 'RECARGA'],
            4 => ['L' => 'S/', 'M' => 'S/', 'O' => 'S/', 'P' => 'S/', 'Q' => 'Ene', 'R' => 'Feb'],
        ];

        $escribir('Enero', $cabecera + [
            5 => ['B' => 1, 'C' => 1, 'E' => $dia('2026-01-05'), 'F' => 'Ana P.', 'G' => 'gps111', 'H' => 'Equipo y Recarga', 'I' => 9921, 'J' => $this->deRosa->id, 'K' => 'Quispe Mamani Rosa Linda', 'L' => 5000, 'M' => 400, 'N' => 'efectivo', 'O' => 50, 'Q' => 5],
            // Otro vehículo del mismo cliente: sin fecha ni cliente (celdas combinadas con las de arriba) ni servicio.
            6 => ['B' => 2, 'C' => 2, 'G' => 'GPS333', 'M' => 160, 'N' => 'Efectivo'],
            // Gasto suelto: la descripción va en la columna de la placa.
            7 => ['B' => 3, 'D' => 1, 'E' => $dia('2026-01-08'), 'F' => 'Ana P.', 'G' => 'Suscripción de la plataforma 30 equipos', 'O' => 138.55, 'P' => 50],
            // Devolución: un ingreso suelto, sin placa ni cliente.
            8 => ['B' => 4, 'D' => 2, 'E' => $dia('2026-01-09'), 'F' => 'Ana P.', 'G' => 'Devolución de la plataforma', 'M' => 19.28],
            9 => ['B' => 5, 'D' => 3, 'F' => 'Ana P.', 'G' => 'Gasto sin fecha', 'O' => 7],
            10 => ['B' => 'Total', 'L' => 5000, 'M' => 579.28, 'O' => 188.55, 'P' => 50],
        ]);
        $escribir('Febrero ', $cabecera + [
            // El equipo de enero, arrastrado: sin montos, solo sus marcas de recarga. No es un renglón de febrero.
            5 => ['B' => 1, 'C' => 1, 'E' => $dia('2026-01-05'), 'F' => 'Ana P.', 'G' => 'GPS111', 'H' => 'Equipo y Recarga', 'I' => 9921, 'J' => $this->deRosa->id, 'K' => 'Quispe Mamani Rosa Linda', 'Q' => 5, 'R' => 5],
            // Con placa y sin el servicio escrito; el código no existe en el sistema; fecha con el año mal puesto.
            6 => ['B' => 2, 'C' => 1, 'E' => $dia('2025-02-10'), 'F' => 'Luis Q.', 'G' => 'GPS222', 'I' => 9922, 'J' => 999999, 'K' => 'Quispe Mamani Rosa Linda', 'L' => 30000, 'M' => 160, 'N' => 'Cta. Bcp'],
            // Una nota a lo ancho de las celdas del cliente.
            7 => ['B' => 3, 'C' => 2, 'E' => $dia('2026-02-12'), 'F' => 'Ana P.', 'G' => 'GPS444', 'H' => 'Equipo y Recarga', 'I' => 'Vehículo de la empresa', 'M' => 150, 'N' => 'Efectivo', 'O' => 50],
            8 => ['B' => 'Total', 'L' => 30000, 'M' => 310, 'O' => 50],
        ]);
        $escribir('Recarga', [
            2 => ['B' => 'RECARGA DE SIM - QUINCENAL'],
            3 => ['B' => 'N°', 'C' => 'Exp.', 'D' => 'Placa', 'E' => 'F. Instalación', 'F' => 'SIM', 'G' => 'Número', 'H' => 'Ene', 'I' => 'Feb', 'J' => 'Mar'],
            4 => ['B' => 1, 'C' => 9921, 'D' => 'GPS111', 'E' => $dia('2026-01-05'), 'F' => 'Claro', 'G' => '900 000 111', 'H' => 5, 'I' => 10],
            // Sin N°: ya no se recarga.
            5 => ['C' => 9922, 'D' => 'GPS222', 'E' => $dia('2026-01-20'), 'F' => 'ENTEL', 'G' => '900 000 222', 'H' => 5],
            6 => ['C' => 'TOTAL', 'H' => 10, 'I' => 10],
            9 => ['B' => 'RECARGA DE SIM - FIN DE MES'],
            10 => ['B' => 'N°', 'C' => 'Exp.', 'D' => 'Placa', 'E' => 'F. Instalación', 'F' => 'SIM', 'G' => 'Número', 'H' => 'Ene', 'I' => 'Feb', 'J' => 'Mar'],
            // «-» como expediente: no es de un cliente y el libro no lo suma.
            11 => ['B' => 1, 'C' => '-', 'D' => 'GPS999', 'E' => $dia('2025-12-31'), 'F' => 'CLARO', 'G' => '900 000 999', 'H' => 5, 'I' => 5],
            12 => ['B' => 2, 'C' => 9922, 'D' => 'GPS333', 'E' => $dia('2026-02-01'), 'F' => 'CLARO', 'G' => '900 000 333', 'I' => 5],
            13 => ['C' => 'TOTAL', 'I' => 5],
        ]);
        $escribir('Semanal', [
            2 => ['B' => 'CONTROL DE RECARGAS SEMANALES'],
            5 => ['B' => '#', 'E' => 'Exp.', 'F' => 'Placa', 'G' => 'F. de instalación', 'H' => 'SIM', 'I' => 'Número', 'J' => 'Enero', 'K' => 'Febrero', 'O' => 'Marzo'],
            6 => ['J' => 1, 'K' => 1, 'L' => 2, 'M' => 3, 'N' => 4, 'O' => 1],
            // Se recargaba por semana y pasó a la lista de fin de mes, donde sigue activo.
            7 => ['B' => 1, 'E' => 9922, 'F' => 'GPS333', 'G' => $dia('2026-02-01'), 'H' => 'CLARO', 'I' => '900 000 333', 'K' => 5, 'M' => 5, 'N' => 10],
            // Solo está en esta lista: sigue activo.
            8 => ['B' => 2, 'E' => 9921, 'F' => 'GPS555', 'G' => $dia('2026-01-15'), 'H' => 'BITEL', 'I' => '900 000 555', 'J' => 5],
            9 => ['B' => 'TOTAL', 'J' => 5, 'K' => 5, 'M' => 5, 'N' => 10],
        ]);
        $escribir('Balance ', [
            4 => ['B' => 1, 'C' => $dia('2026-01-01'), 'E' => 579.28, 'G' => 238.55, 'H' => 15],
            5 => ['B' => 2, 'C' => $dia('2026-02-01'), 'E' => 310, 'G' => 50, 'H' => 35],
            20 => ['B' => 'EFECTIVO', 'D' => $dia('2026-11-30'), 'E' => 500.4],
            21 => ['B' => 'YAPE', 'E' => 45.25],
            24 => ['B' => 'ENTREGA DE EFECTIVO LUIS', 'D' => $dia('2026-06-01'), 'E' => 200],
            25 => ['D' => $dia('2026-11-30'), 'E' => 100],
            26 => ['B' => 'SALDO DISPONIBLE EN CAJA CHICA', 'E' => 245.65],
            28 => ['B' => 'N°', 'C' => 'RESPONSABLE', 'D' => 'DESCRIPCIÓN', 'F' => 'FECHA MOV.', 'G' => 'FECHA PAGO', 'I' => 'MONTO'],
            29 => ['B' => 1, 'C' => 'Ana P.', 'D' => 'Faltante de caja de agosto', 'F' => $dia('2026-08-04'), 'G' => $dia('2026-12-31'), 'I' => 72.52],
            30 => ['B' => 'TOTAL', 'I' => 72.52],
        ]);
        $libro->removeSheetByIndex(0);

        return new Xlsx($libro);
    }

    public function test_carga_cada_renglon_en_el_mes_de_su_hoja_con_sus_montos_y_sus_enlaces(): void
    {
        $ana = User::factory()->create(['name' => 'Ana Prueba', 'username' => 'ana-gps']);

        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('Año 2026 — renglones nuevos: 6 · ya estaban: 0')
            ->expectsOutputToContain('Enlazados a su préstamo: 2 · solo al cliente: 1')
            ->expectsOutputToContain('Los tres totales de cada mes son los de la hoja Balance del libro.')
            ->expectsOutputToContain('Enero fila 9: Renglón con monto y sin fecha legible: no se cargó.')
            ->expectsOutputToContain('Fecha 10/02/2025 fuera del mes de su hoja')
            ->assertSuccessful();

        $renglones = CajaGpsMovimiento::query()->orderBy('id')->get();
        $resumen = fn (CajaGpsMovimiento $r): array => [
            $r->periodo->toDateString(), $r->fecha->toDateString(), $r->placa, $r->descripcion, (float) $r->ingreso, $r->forma_pago,
            (float) $r->egreso_ruhavik, (float) $r->egreso_penalidad, $r->credit_id,
        ];
        $this->assertSame([
            ['2026-01-01', '2026-01-05', 'GPS111', 'Equipo y Recarga', 400.0, 'Efectivo', 50.0, 0.0, $this->deRosa->id],
            // Sin fecha, sin cliente y sin servicio: los toma del renglón de arriba (celdas combinadas).
            ['2026-01-01', '2026-01-05', 'GPS333', 'Equipo y Recarga', 160.0, 'Efectivo', 0.0, 0.0, $this->deRosa->id],
            ['2026-01-01', '2026-01-08', null, 'Suscripción de la plataforma 30 equipos', 0.0, null, 138.55, 50.0, null],
            ['2026-01-01', '2026-01-09', null, 'Devolución de la plataforma', 19.28, null, 0.0, 0.0, null],
            // El equipo arrastrado de enero no entra; la fecha de 2025 se queda como está, en la hoja de febrero.
            ['2026-02-01', '2025-02-10', 'GPS222', LibroDeCajaGps::SIN_DETALLE, 160.0, 'Cta. BCP', 0.0, 0.0, null],
            ['2026-02-01', '2026-02-12', 'GPS444', 'Equipo y Recarga', 150.0, 'Efectivo', 50.0, 0.0, null],
        ], $renglones->map($resumen)->all());

        $primero = $renglones->first();
        $this->assertSame(
            ['9921', (string) $this->deRosa->id, 'Quispe Mamani Rosa Linda', 5000.0, 'Ana P.', $ana->id, 'excel', $this->deRosa->client_id],
            [$primero->expediente, $primero->codigo, $primero->cliente_nombre, (float) $primero->monto_prestamo, $primero->usuario, $primero->registrado_por, $primero->origen, $primero->client_id],
        );
        // Código que no existe en el sistema: queda enlazado solo al cliente de ese expediente, con el código del libro anotado.
        $sinCodigo = $renglones[4];
        $this->assertSame([$this->deOtro->client_id, null, '999999'], [$sinCodigo->client_id, $sinCodigo->credit_id, $sinCodigo->codigo]);
        // La nota escrita en la columna del expediente va donde se lee: en el nombre.
        $this->assertSame([null, 'Vehículo de la empresa', null], [$renglones[5]->expediente, $renglones[5]->cliente_nombre, $renglones[5]->client_id]);

        // Una sola fila de auditoría por toda la carga, no una por renglón, equipo o recarga.
        $this->assertSame(1, DB::table('activity_log')->where('log_name', 'auditoria')->where('description', 'like', 'Cargó el Excel de la caja del GPS%')->count());
        $this->assertSame(0, DB::table('activity_log')->whereIn('subject_type', [CajaGpsMovimiento::class, CajaGpsEquipo::class, CajaGpsRecarga::class, CajaGpsEntrega::class])->count());
    }

    public function test_carga_los_equipos_de_cada_lista_con_lo_recargado_por_mes(): void
    {
        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('Equipos nuevos: 6 · ya estaban: 0 · recargas nuevas: 8')
            ->expectsOutputToContain('Equipo GPS999 con «-» como expediente')
            ->expectsOutputToContain('Equipo GPS333 de la lista semanal: sigue activo en otra lista')
            ->assertSuccessful();

        $equipos = CajaGpsEquipo::query()->with('recargas')->orderBy('id')->get();
        $resumen = fn (CajaGpsEquipo $e): array => [
            $e->modalidad, $e->placa, $e->expediente, $e->fecha_instalacion->toDateString(), $e->operador, $e->activo, $e->cuenta_en_caja, $e->client_id,
            $e->recargas->sortBy('periodo')->mapWithKeys(fn (CajaGpsRecarga $r): array => [$r->periodo->month => (float) $r->monto])->all(),
        ];
        $this->assertSame([
            ['quincenal', 'GPS111', '9921', '2026-01-05', 'CLARO', true, true, $this->deRosa->client_id, [1 => 5.0, 2 => 10.0]],
            // Sin N° en su lista: dado de baja.
            ['quincenal', 'GPS222', '9922', '2026-01-20', 'ENTEL', false, true, $this->deOtro->client_id, [1 => 5.0]],
            // «-» como expediente: sus recargas no salen de la caja.
            ['fin_de_mes', 'GPS999', null, '2025-12-31', 'CLARO', true, false, null, [1 => 5.0, 2 => 5.0]],
            ['fin_de_mes', 'GPS333', '9922', '2026-02-01', 'CLARO', true, true, $this->deOtro->client_id, [2 => 5.0]],
            // La fila semanal del que pasó a otra lista queda de baja, con las recargas del mes sumadas (5 + 5 + 10).
            ['semanal', 'GPS333', '9922', '2026-02-01', 'CLARO', false, true, $this->deOtro->client_id, [2 => 20.0]],
            ['semanal', 'GPS555', '9921', '2026-01-15', 'BITEL', true, true, $this->deRosa->client_id, [1 => 5.0]],
        ], $equipos->map($resumen)->all());
        $this->assertSame('900 000 111', $equipos->first()->numero);

        $arqueo = CajaGpsArqueo::sole();
        $this->assertSame([2026, '2026-11-30', 500.4, 45.25], [$arqueo->anio, $arqueo->fecha->toDateString(), (float) $arqueo->efectivo, (float) $arqueo->yape]);
        $this->assertSame(
            [['2026-06-01', 'Luis', 200.0], ['2026-11-30', 'Luis', 100.0]],
            CajaGpsEntrega::orderBy('fecha')->get()->map(fn (CajaGpsEntrega $e): array => [$e->fecha->toDateString(), $e->entregado_a, (float) $e->monto])->all(),
        );
        $cuenta = CajaGpsCuentaPorCobrar::sole();
        $this->assertSame([2026, 'Ana P.', 'Faltante de caja de agosto', '2026-08-04', '2026-12-31', 72.52], [
            $cuenta->anio, $cuenta->responsable, $cuenta->descripcion, $cuenta->fecha_movimiento->toDateString(), $cuenta->fecha_pago->toDateString(), (float) $cuenta->monto,
        ]);
    }

    public function test_cargar_el_mismo_libro_otra_vez_no_duplica_y_solo_trae_las_recargas_que_faltan(): void
    {
        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])->assertSuccessful();
        CajaGpsArqueo::sole()->update(['efectivo' => 950]);
        $renglon = CajaGpsMovimiento::where('descripcion', 'Devolución de la plataforma')->sole();
        $renglon->update(['ingreso' => 25]);
        $equipo = CajaGpsEquipo::where('placa', 'GPS111')->sole();
        // En el sistema corrigieron la recarga de enero y quitaron la de febrero.
        $equipo->recargas()->whereDate('periodo', '2026-01-01')->update(['monto' => 7]);
        $equipo->recargas()->whereDate('periodo', '2026-02-01')->delete();

        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('renglones nuevos: 0 · ya estaban: 6')
            ->expectsOutputToContain('Equipos nuevos: 0 · ya estaban: 6 · recargas nuevas: 1')
            ->expectsOutputToContain('cuentas por cobrar nuevas: 0 · arqueo: ya había uno de ese año; no se cambia')
            ->assertSuccessful();

        $this->assertDatabaseCount('caja_gps_movimientos', 6);
        $this->assertDatabaseCount('caja_gps_equipos', 6);
        $this->assertDatabaseCount('caja_gps_entregas', 2);
        $this->assertDatabaseCount('caja_gps_cuentas_por_cobrar', 1);
        // Lo corregido en el sistema después de la carga se respeta; del libro solo vuelve la recarga que ya no estaba.
        $this->assertSame([950.0, 25.0], [(float) CajaGpsArqueo::sole()->efectivo, (float) $renglon->fresh()->ingreso]);
        $this->assertSame([1 => 7.0, 2 => 10.0], $equipo->recargas()->orderBy('periodo')->get()->mapWithKeys(fn (CajaGpsRecarga $r): array => [$r->periodo->month => (float) $r->monto])->all());
    }

    public function test_la_prueba_en_seco_coteja_con_el_balance_del_libro_y_no_guarda_nada(): void
    {
        $auditoriaAntes = DB::table('activity_log')->count();

        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo, '--dry-run' => true])
            ->expectsOutputToContain('Prueba en seco: no se guarda nada.')
            ->expectsOutputToContain('renglones nuevos: 6')
            ->expectsOutputToContain('Los tres totales de cada mes son los de la hoja Balance del libro.')
            ->assertSuccessful();

        foreach (['caja_gps_movimientos', 'caja_gps_equipos', 'caja_gps_recargas', 'caja_gps_arqueos', 'caja_gps_entregas', 'caja_gps_cuentas_por_cobrar'] as $tabla) {
            $this->assertDatabaseCount($tabla, 0);
        }
        $this->assertDatabaseCount('activity_log', $auditoriaAntes);
    }

    public function test_la_carga_no_escribe_en_el_sistema_de_prestamos_ni_en_la_caja_del_area_legal(): void
    {
        $foto = fn (): array => [
            Client::query()->orderBy('id')->get()->map->getAttributes()->all(),
            Credit::query()->orderBy('id')->get()->map->getAttributes()->all(),
            DB::table('vehiculos')->orderBy('id')->get()->all(),
            DB::table('incomes')->count(), DB::table('expenses')->count(), DB::table('payments')->count(),
            DB::table('cash_openings')->count(), DB::table('area_legal_movimientos')->count(), DB::table('vehiculo_gps_cuentas')->count(),
        ];
        $antes = $foto();

        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])->assertSuccessful();

        $this->assertEquals($antes, $foto());
    }

    public function test_un_archivo_que_no_existe_o_sin_hojas_de_mes_se_rechaza(): void
    {
        $this->artisan('caja-gps:cargar-excel', ['archivo' => '/no/existe.xlsx'])
            ->expectsOutputToContain('No se encontró el archivo')
            ->assertFailed();

        $vacio = new Spreadsheet;
        $vacio->getActiveSheet()->setTitle('Resumen')->setCellValue('A1', 'nada');
        (new Xlsx($vacio))->save($this->archivo);

        $this->artisan('caja-gps:cargar-excel', ['archivo' => $this->archivo])
            ->expectsOutputToContain('El libro no trae ningún renglón en sus hojas mensuales.')
            ->assertFailed();
        $this->assertDatabaseCount('caja_gps_movimientos', 0);
    }
}
