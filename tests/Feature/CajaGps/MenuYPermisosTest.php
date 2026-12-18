<?php

namespace Tests\Feature\CajaGps;

use App\Livewire\Users\Perms;
use App\Models\User;
use App\Support\MenuLateral;
use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\RoleSetupSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * 18/12/2026 (Antony): «necesito un módulo que no diga legal sino GPS, con lo mismo: apertura,
 * ingresos, egreso». El GPS va en el menú con Apertura de Caja (el balance), Ingreso y Egreso, cada
 * una con su permiso, como las del Área Legal.
 */
class MenuYPermisosTest extends TestCase
{
    use RefreshDatabase;

    /** Ruta (y permiso, que se llama igual) => título de la pantalla. */
    private const PANTALLAS = [
        'gps.apertura' => 'GPS · BALANCE DE CAJA',
        'gps.ingresos' => 'GPS · INGRESOS',
        'gps.egresos' => 'GPS · EGRESOS',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionCatalogSeeder::class);
        $this->seed(RoleSetupSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_el_menu_trae_el_gps_con_sus_tres_pantallas(): void
    {
        $gps = collect(MenuLateral::items())->firstWhere('id', 'gps');

        $this->assertSame('GPS', $gps['title']);
        $this->assertSame(['Apertura Caja', 'Ingreso', 'Egreso'], array_column($gps['children'], 'title'));
        $this->assertSame(array_keys(self::PANTALLAS), array_column($gps['children'], 'route'));
        $this->assertSame(array_keys(self::PANTALLAS), $gps['canAny']);
    }

    public function test_cada_pantalla_abre_con_su_permiso_y_se_niega_sin_el(): void
    {
        $sinPermiso = User::factory()->create(['username' => 'gps-sin-permiso']);
        // Las pantallas del Área Legal no abren las del GPS: son dos cajas aparte.
        $soloLegal = User::factory()->create(['username' => 'gps-solo-legal']);
        $soloLegal->givePermissionTo(['legal.apertura', 'legal.ingresos', 'legal.egresos']);

        foreach (self::PANTALLAS as $ruta => $titulo) {
            $usuario = User::factory()->create(['username' => str_replace('.', '-', $ruta)]);
            $usuario->givePermissionTo($ruta);

            $this->actingAs($usuario)->get(route($ruta))
                ->assertOk()
                ->assertSee($titulo);
            // Quien solo tiene esa pantalla aterriza en ella al iniciar sesión.
            $this->assertSame($ruta, MenuLateral::rutaInicio($usuario));

            // Las otras dos no le abren, y a quien no tiene ninguna tampoco.
            foreach (array_diff(array_keys(self::PANTALLAS), [$ruta]) as $otra) {
                $this->get(route($otra))->assertForbidden();
            }
            $this->actingAs($sinPermiso)->get(route($ruta))->assertForbidden();
            $this->actingAs($soloLegal)->get(route($ruta))->assertForbidden();
        }
    }

    public function test_el_director_ve_las_tres_en_el_menu(): void
    {
        $director = User::factory()->create(['username' => 'gps-director']);
        $director->assignRole('director');

        $html = $this->actingAs($director)->get(route('gps.apertura'))->assertOk()->getContent();

        foreach (array_keys(self::PANTALLAS) as $ruta) {
            $this->assertStringContainsString(route($ruta), $html, "el menú enlaza {$ruta}");
        }
    }

    public function test_los_tres_permisos_se_ofrecen_en_la_pantalla_de_permisos(): void
    {
        $director = User::factory()->create(['username' => 'gps-director-perms']);
        $director->assignRole('director');
        $usuario = User::factory()->create(['username' => 'gps-a-marcar']);
        $this->actingAs($director);

        $grupos = Livewire::test(Perms::class, ['id' => $usuario->id])->get('aclGroups');

        $this->assertSame('GPS', $grupos['gps']['title']);
        $this->assertSame(array_keys(self::PANTALLAS), array_column($grupos['gps']['items'], 'key'));
    }
}
