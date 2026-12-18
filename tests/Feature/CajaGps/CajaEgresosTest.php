<?php

namespace Tests\Feature\CajaGps;

use App\Livewire\CajaGps\Egresos;
use App\Models\CajaGpsEquipo;
use App\Models\CajaGpsMovimiento;
use App\Models\CajaGpsRecarga;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\AreaLegal\ConDatosDelSistema;
use Tests\TestCase;

/**
 * GPS · Egreso (18/12/2026, Antony: «este es su Excel»): lo gastado en el mes por la caja propia del
 * GPS en sus tres rubros. Ruhavik y Penalidad van por renglón; la recarga de SIM va por equipo y por
 * mes, como la hoja «Recarga» del libro: la lista de equipos con lo recargado a cada uno.
 */
class CajaEgresosTest extends TestCase
{
    use ConDatosDelSistema, RefreshDatabase;

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-20 10:00:00');
        $this->usuario = $this->usuarioCon('gps.egresos');
        $this->actingAs($this->usuario);
    }

    private function recargar(CajaGpsEquipo $equipo, string $periodo, float $monto = 5): CajaGpsRecarga
    {
        return CajaGpsRecarga::create(['equipo_id' => $equipo->id, 'periodo' => $periodo, 'monto' => $monto]);
    }

    public function test_la_pantalla_lista_lo_gastado_en_el_mes_con_el_total_de_cada_rubro(): void
    {
        CajaGpsMovimiento::factory()->equipo(400, 50)->create(['fecha' => '2026-11-02', 'placa' => 'GPS111']);
        CajaGpsMovimiento::factory()->gasto(86.5)->create(['fecha' => '2026-11-04', 'descripcion' => 'Pasaje de instalación']);
        CajaGpsMovimiento::factory()->gasto(0)->create(['fecha' => '2026-11-05', 'descripcion' => 'Multa por pago tardío', 'egreso_penalidad' => 30]);
        CajaGpsMovimiento::factory()->create(['fecha' => '2026-11-06', 'placa' => 'GPS222']);
        CajaGpsMovimiento::factory()->gasto(999)->create(['fecha' => '2026-12-01', 'descripcion' => 'Gasto de diciembre']);
        $this->recargar(CajaGpsEquipo::factory()->create(['placa' => 'GPS111']), '2026-11-01');
        $this->recargar(CajaGpsEquipo::factory()->finDeMes()->create(['placa' => 'GPS333']), '2026-11-01', 10);
        // Sus recargas no salen de esta caja: se ve en la lista, pero no entra en el total.
        $this->recargar(CajaGpsEquipo::factory()->fueraDeLaCaja()->create(['placa' => 'GPS444']), '2026-11-01');

        $this->get(route('gps.egresos', ['anio' => 2026, 'mes' => 11]))
            ->assertOk()
            ->assertSee('Pasaje de instalación')
            ->assertSee('Multa por pago tardío')
            ->assertSee('GPS333')
            ->assertSee('no sale de la caja')
            ->assertDontSee('GPS222')
            ->assertDontSee('Gasto de diciembre');

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)
            ->assertViewHas('totales', ['ruhavik' => 136.5, 'penalidad' => 30.0, 'recarga' => 15.0])
            ->assertViewHas('total', 181.5);
    }

    public function test_la_recarga_de_un_equipo_se_anota_se_corrige_y_se_quita_en_el_mes_que_se_mira(): void
    {
        $equipo = CajaGpsEquipo::factory()->create(['placa' => 'GPS111']);
        $deOctubre = $this->recargar($equipo, '2026-10-01');

        $pantalla = Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)
            ->call('anotarRecarga', $equipo->id, '5')
            ->assertViewHas('totales', fn (array $totales): bool => $totales['recarga'] === 5.0);
        $this->assertDatabaseHas('caja_gps_recargas', ['equipo_id' => $equipo->id, 'periodo' => '2026-11-01', 'monto' => 5, 'registrado_por' => $this->usuario->id]);

        // Corregirla no crea otra: una recarga por equipo y por mes.
        $pantalla->call('anotarRecarga', $equipo->id, '10.50')
            ->assertViewHas('totales', fn (array $totales): bool => $totales['recarga'] === 10.5);
        $this->assertSame(1, CajaGpsRecarga::whereDate('periodo', '2026-11-01')->count());

        $pantalla->call('anotarRecarga', $equipo->id, 'cinco');
        $pantalla->call('anotarRecarga', $equipo->id, '-5');
        $this->assertSame(10.5, (float) CajaGpsRecarga::whereDate('periodo', '2026-11-01')->sole()->monto);

        // En blanco, el equipo no se recargó ese mes; la de octubre no se toca.
        $pantalla->call('anotarRecarga', $equipo->id, '')
            ->assertViewHas('totales', fn (array $totales): bool => $totales['recarga'] === 0.0);
        $this->assertSame([$deOctubre->id], CajaGpsRecarga::pluck('id')->all());
    }

    public function test_anotar_a_los_que_faltan_marca_la_recarga_usual_solo_a_los_activos_de_esa_lista_sin_recarga(): void
    {
        $falta = CajaGpsEquipo::factory()->create(['placa' => 'GPS111']);
        $yaTiene = CajaGpsEquipo::factory()->create(['placa' => 'GPS222']);
        $this->recargar($yaTiene, '2026-11-01', 20);
        $deBaja = CajaGpsEquipo::factory()->deBaja()->create(['placa' => 'GPS333']);
        $deOtraLista = CajaGpsEquipo::factory()->finDeMes()->create(['placa' => 'GPS444']);
        $instaladoDespues = CajaGpsEquipo::factory()->create(['placa' => 'GPS555', 'fecha_instalacion' => '2026-12-03']);
        $semanal = CajaGpsEquipo::factory()->create(['placa' => 'GPS666', 'modalidad' => 'semanal']);

        $pantalla = Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)
            ->call('recargarLosQueFaltan', 'quincenal');

        $delMes = fn (): array => CajaGpsRecarga::whereDate('periodo', '2026-11-01')->orderBy('equipo_id')->get()
            ->map(fn (CajaGpsRecarga $recarga): array => [$recarga->equipo_id, (float) $recarga->monto])->all();
        $this->assertSame([[$falta->id, 5.0], [$yaTiene->id, 20.0]], $delMes());

        // La lista semanal no tiene monto usual: no se marca en bloque.
        $pantalla->call('recargarLosQueFaltan', 'semanal');
        $this->assertSame([[$falta->id, 5.0], [$yaTiene->id, 20.0]], $delMes());

        $pantalla->call('recargarLosQueFaltan', 'fin_de_mes');
        $this->assertSame([[$falta->id, 5.0], [$yaTiene->id, 20.0], [$deOtraLista->id, 5.0]], $delMes());
        $this->assertSame(0, CajaGpsRecarga::whereIn('equipo_id', [$deBaja->id, $instaladoDespues->id, $semanal->id])->count());
    }

    public function test_un_equipo_se_registra_se_da_de_baja_y_solo_se_elimina_si_no_tiene_recargas(): void
    {
        $cliente = $this->prestamo('9921', 'GPS111')->client;

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)
            ->call('nuevoEquipo')
            ->assertSet('equipoAbierto', true)
            ->assertSet('equipoInstalacion', '2026-11-20')
            ->call('guardarEquipo')
            ->assertHasErrors('equipoPlaca')
            ->set('equipoPlaca', 'gps111')
            ->set('equipoExpediente', '9921')
            ->set('equipoOperador', 'claro')
            ->set('equipoNumero', '900 000 111')
            ->set('equipoModalidad', 'fin_de_mes')
            ->call('guardarEquipo')
            ->assertHasNoErrors()
            ->assertSet('equipoAbierto', false)
            ->assertSee('900 000 111');

        $equipo = CajaGpsEquipo::sole();
        $this->assertSame(
            ['GPS111', '9921', $cliente->id, '2026-11-20', 'CLARO', '900 000 111', 'fin_de_mes', true, true, $this->usuario->id],
            [$equipo->placa, $equipo->expediente, $equipo->client_id, $equipo->fecha_instalacion->toDateString(), $equipo->operador, $equipo->numero,
                $equipo->modalidad, $equipo->activo, $equipo->cuenta_en_caja, $equipo->registrado_por],
        );

        // Con una recarga anotada ya no se elimina: se da de baja.
        $this->recargar($equipo, '2026-11-01');
        Livewire::test(Egresos::class)->call('eliminarEquipo', $equipo->id);
        $this->assertModelExists($equipo);

        Livewire::test(Egresos::class)->call('editarEquipo', $equipo->id)
            ->assertSet('equipoPlaca', 'GPS111')
            ->set('equipoActivo', false)
            ->call('guardarEquipo')
            ->assertHasNoErrors();
        $this->assertFalse($equipo->fresh()->activo);

        // Dado de baja: sigue en noviembre, donde tiene su recarga, y ya no sale en diciembre salvo que se pida verlo.
        Livewire::withQueryParams(['anio' => 2026, 'mes' => 11])->test(Egresos::class)->assertSee('900 000 111');
        Livewire::withQueryParams(['anio' => 2026, 'mes' => 12])->test(Egresos::class)
            ->assertDontSee('900 000 111')
            ->set('verBajas', true)
            ->assertSee('900 000 111');

        $sinRecargas = CajaGpsEquipo::factory()->create(['placa' => 'GPS222']);
        Livewire::test(Egresos::class)->call('eliminarEquipo', $sinRecargas->id);
        $this->assertModelMissing($sinRecargas);
    }

    public function test_editar_un_renglon_cambia_sus_montos_y_lo_deja_en_su_mes_salvo_que_cambie_la_fecha(): void
    {
        // Como los renglones del Excel con fecha de otro mes: es de la hoja de junio aunque su fecha diga mayo.
        $renglon = CajaGpsMovimiento::factory()->gasto(50)->create(['fecha' => '2026-05-30', 'periodo' => '2026-06-01', 'descripcion' => 'Copias']);

        Livewire::withQueryParams(['anio' => 2026, 'mes' => 6])->test(Egresos::class)
            ->call('editar', $renglon->id)
            ->assertSet('editando', $renglon->id)
            ->assertSet('egresoRuhavik', '50.00')
            ->assertSet('fecha', '2026-05-30')
            ->set('egresoRuhavik', '65.50')
            ->set('egresoPenalidad', '20')
            ->call('guardar')
            ->assertHasNoErrors()
            ->assertSet('mes', '6');

        $renglon->refresh();
        $this->assertSame(['2026-06-01', 65.5, 20.0], [$renglon->periodo->toDateString(), (float) $renglon->egreso_ruhavik, (float) $renglon->egreso_penalidad]);

        Livewire::test(Egresos::class)->call('editar', $renglon->id)->set('fecha', '2026-07-02')->call('guardar')->assertSet('mes', '7');
        $this->assertSame('2026-07-01', $renglon->fresh()->periodo->toDateString());
    }

    public function test_eliminar_un_renglon_lo_quita_y_queda_en_la_auditoria(): void
    {
        $renglon = CajaGpsMovimiento::factory()->gasto(50)->create(['fecha' => '2026-11-10', 'descripcion' => 'Copias']);

        Livewire::test(Egresos::class)->call('editar', $renglon->id)->call('eliminar', $renglon->id)
            ->assertSet('formularioAbierto', false)
            ->assertDontSee('Copias');

        $this->assertModelMissing($renglon);
        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auditoria', 'event' => 'deleted', 'subject_type' => CajaGpsMovimiento::class,
            'subject_id' => $renglon->id, 'causer_id' => $this->usuario->id, 'module' => 'Caja GPS',
        ]);
    }

    public function test_sin_el_permiso_de_egreso_no_se_registra_ni_se_recarga_ni_se_toca_un_equipo(): void
    {
        $renglon = CajaGpsMovimiento::factory()->gasto(50)->create(['fecha' => '2026-11-10']);
        $equipo = CajaGpsEquipo::factory()->create(['placa' => 'GPS111']);
        $this->actingAs($this->usuarioCon('gps.ingresos', 'gps.apertura', 'legal.egresos'));

        $this->get(route('gps.egresos'))->assertForbidden();
        Livewire::test(Egresos::class)->call('nuevo')->assertForbidden();
        Livewire::test(Egresos::class)->call('editar', $renglon->id)->assertForbidden();
        Livewire::test(Egresos::class)->call('eliminar', $renglon->id)->assertForbidden();
        Livewire::test(Egresos::class)->call('anotarRecarga', $equipo->id, '5')->assertForbidden();
        Livewire::test(Egresos::class)->call('recargarLosQueFaltan', 'quincenal')->assertForbidden();
        Livewire::test(Egresos::class)->call('nuevoEquipo')->assertForbidden();
        Livewire::test(Egresos::class)->call('editarEquipo', $equipo->id)->assertForbidden();
        Livewire::test(Egresos::class)->set('equipoPlaca', 'GPS999')->call('guardarEquipo')->assertForbidden();
        Livewire::test(Egresos::class)->call('eliminarEquipo', $equipo->id)->assertForbidden();

        $this->assertModelExists($renglon);
        $this->assertSame([$equipo->id], CajaGpsEquipo::pluck('id')->all());
        $this->assertDatabaseCount('caja_gps_recargas', 0);
    }
}
