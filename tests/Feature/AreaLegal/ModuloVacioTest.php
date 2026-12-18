<?php

namespace Tests\Feature\AreaLegal;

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
 * 18/12/2026 (Antony): «habilítame el módulo vacío con estos 3 nuevos menús».
 * El Área Legal vuelve al menú con Apertura de Caja, Ingreso y Egreso —vacías
 * por ahora—, cada una con su permiso. El módulo anterior (garantías, notaría,
 * expedientes, papeletas, su caja) sigue oculto con config legal.activo.
 */
class ModuloVacioTest extends TestCase
{
    use RefreshDatabase;

    /** Ruta (y permiso, que se llama igual) => título de la pantalla. */
    private const PANTALLAS = [
        'legal.apertura' => 'ÁREA LEGAL · APERTURA DE CAJA',
        'legal.ingresos' => 'ÁREA LEGAL · INGRESOS',
        'legal.egresos' => 'ÁREA LEGAL · EGRESOS',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // Como en producción: phpunit.xml enciende el interruptor para las pruebas del módulo anterior.
        config(['legal.activo' => false]);
        $this->seed(PermissionCatalogSeeder::class);
        $this->seed(RoleSetupSeeder::class);
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_el_menu_trae_el_area_legal_con_sus_tres_pantallas(): void
    {
        $legal = collect(MenuLateral::items())->firstWhere('id', 'legal');

        $this->assertSame(['Apertura Caja', 'Ingreso', 'Egreso'], array_column($legal['children'], 'title'));
        $this->assertSame(array_keys(self::PANTALLAS), array_column($legal['children'], 'route'));
        $this->assertSame(array_keys(self::PANTALLAS), $legal['canAny']);
    }

    public function test_cada_pantalla_abre_vacia_con_su_permiso_y_se_niega_sin_el(): void
    {
        $sinPermiso = User::factory()->create(['username' => 'legal-sin-permiso']);

        foreach (self::PANTALLAS as $ruta => $titulo) {
            $usuario = User::factory()->create(['username' => str_replace('.', '-', $ruta)]);
            $usuario->givePermissionTo($ruta);

            $this->actingAs($usuario)->get(route($ruta))
                ->assertOk()
                ->assertSee($titulo)
                ->assertSee('Esta pantalla del Área Legal está en preparación.');
            // Quien solo tiene esa pantalla aterriza en ella al iniciar sesión.
            $this->assertSame($ruta, MenuLateral::rutaInicio($usuario));

            // Las otras dos no le abren, y a quien no tiene ninguna tampoco.
            foreach (array_diff(array_keys(self::PANTALLAS), [$ruta]) as $otra) {
                $this->get(route($otra))->assertForbidden();
            }
            $this->actingAs($sinPermiso)->get(route($ruta))->assertForbidden();
        }
    }

    public function test_el_director_ve_las_tres_y_el_modulo_anterior_sigue_oculto(): void
    {
        $director = User::factory()->create(['username' => 'legal-director']);
        $director->assignRole('director');
        $this->actingAs($director);

        $html = $this->get(route('legal.apertura'))->assertOk()->getContent();

        foreach (array_keys(self::PANTALLAS) as $ruta) {
            $this->assertStringContainsString(route($ruta), $html, "el menú enlaza {$ruta}");
        }
        $this->assertStringNotContainsString('Garantías SIGM', $html);
        $this->assertStringNotContainsString('legal-bell', $html);
        $this->get(route('legal.caja'))->assertNotFound();
        $this->get(route('legal.garantias.index'))->assertNotFound();
    }

    public function test_los_tres_permisos_se_ofrecen_en_la_pantalla_de_permisos(): void
    {
        $director = User::factory()->create(['username' => 'legal-director-perms']);
        $director->assignRole('director');
        $usuario = User::factory()->create(['username' => 'legal-a-marcar']);
        $this->actingAs($director);

        $grupos = Livewire::test(Perms::class, ['id' => $usuario->id])->get('aclGroups');

        $this->assertSame('Área Legal', $grupos['legal']['title']);
        $this->assertSame(array_keys(self::PANTALLAS), array_column($grupos['legal']['items'], 'key'));
    }
}
