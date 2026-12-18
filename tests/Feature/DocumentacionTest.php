<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Documentacion\Manual;
use App\Support\Documentos\ModelosContrato;
use App\Support\TiposCredito;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Documentación (18/12/2026, Antony): la opción del menú que dice qué
 * significa cada cosa del sistema. La ve cualquier usuario; el texto de cada
 * capítulo es un Markdown de resources/documentacion/ y las listas salen de
 * los catálogos del sistema.
 */
class DocumentacionTest extends TestCase
{
    use RefreshDatabase;

    /** Un usuario sin ningún permiso ni rol: el que menos puede ver. */
    private function usuarioSinModulos(): User
    {
        DB::table('headquarters')->insertOrIgnore([
            'id' => 1, 'name' => 'Principal', 'empresa' => 'Huacachin',
            'status' => 'active', 'sort_order' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::factory()->create(['username' => 'sin-modulos', 'headquarter_id' => 1]);
    }

    public function test_la_abre_un_usuario_sin_ningun_modulo_y_la_tiene_en_su_menu(): void
    {
        $usuario = $this->usuarioSinModulos();
        $primero = route('documentacion.index', Manual::primero());

        $this->actingAs($usuario)->get('/documentacion')->assertRedirect($primero);

        $this->actingAs($usuario)->get($primero)
            ->assertOk()
            ->assertSee('href="'.route('documentacion.index').'"', false)
            ->assertSee('Documentación')
            ->assertSee('<h3 id="copropietario">Copropietario</h3>', false)
            ->assertSee($primero.'#copropietario', false);
    }

    public function test_sin_iniciar_sesion_manda_al_login(): void
    {
        $this->get(route('documentacion.index', Manual::primero()))->assertRedirect(route('login'));
    }

    public function test_un_capitulo_que_no_existe_da_404(): void
    {
        $this->actingAs($this->usuarioSinModulos())->get('/documentacion/no-existe')->assertNotFound();
    }

    public function test_cada_capitulo_tiene_su_texto_con_secciones_y_resuelve_sus_tablas(): void
    {
        foreach (array_keys(Manual::CAPITULOS) as $clave) {
            $capitulo = Manual::capitulo($clave);

            $this->assertNotEmpty($capitulo['secciones'], "el capítulo «{$clave}» no tiene ninguna sección (##)");
            $this->assertStringNotContainsString('[[tabla:', $capitulo['html'], "el capítulo «{$clave}» dejó una tabla sin armar");
        }
    }

    public function test_los_enlaces_entre_capitulos_llevan_a_un_titulo_que_existe(): void
    {
        $anclas = [];
        foreach (Manual::indice() as $capitulo) {
            preg_match_all('/<h[23] id="([^"]+)"/', $capitulo['html'], $titulos);
            $anclas[$capitulo['clave']] = $titulos[1];
        }

        $rotos = [];
        foreach (Manual::indice() as $capitulo) {
            preg_match_all('/<a href="([^":]*)"/', $capitulo['html'], $enlaces);
            foreach ($enlaces[1] as $enlace) {
                [$destino, $ancla] = array_pad(explode('#', $enlace, 2), 2, null);
                $destino = $destino === '' ? $capitulo['clave'] : $destino;
                if (! isset($anclas[$destino]) || ($ancla !== null && ! in_array($ancla, $anclas[$destino], true))) {
                    $rotos[] = "{$capitulo['clave']} → {$enlace}";
                }
            }
        }

        $this->assertSame([], $rotos, 'Estos enlaces de la documentación no llevan a ningún capítulo o título.');
    }

    public function test_la_lista_de_modelos_de_contrato_trae_todo_el_catalogo(): void
    {
        $html = Manual::capitulo('contratos')['html'];

        foreach (ModelosContrato::nombres() as $nombre) {
            $this->assertStringContainsString('<strong>'.Str::before($nombre, ' ').'</strong>', $html);
        }
    }

    public function test_la_tabla_de_t_credito_trae_todas_las_opciones_de_la_ficha(): void
    {
        $html = Manual::capitulo('clientes')['html'];

        foreach (TiposCredito::OPCIONES as $opcion) {
            $this->assertStringContainsString('<strong>'.e($opcion).'</strong>', $html);
        }
    }

    public function test_los_titulos_del_texto_son_el_indice_y_cada_uno_lleva_su_ancla(): void
    {
        $compuesto = Manual::componer("## Estado del cliente\n\n### Cesado\n\nTexto.\n\n## Datos\n\n### Cesado\n\nOtro texto.");

        $this->assertSame([
            ['id' => 'estado-del-cliente', 'titulo' => 'Estado del cliente', 'terminos' => [['id' => 'cesado', 'titulo' => 'Cesado']]],
            ['id' => 'datos', 'titulo' => 'Datos', 'terminos' => [['id' => 'cesado-2', 'titulo' => 'Cesado']]],
        ], $compuesto['secciones']);
        $this->assertStringContainsString('<h2 id="estado-del-cliente">Estado del cliente</h2>', $compuesto['html']);
        $this->assertStringContainsString('<h3 id="cesado-2">Cesado</h3>', $compuesto['html']);
    }

    public function test_lo_que_falta_confirmar_se_cuenta_y_se_resalta(): void
    {
        $compuesto = Manual::componer("## Aval\n\n> **Por confirmar:** ¿firma el contrato?\n\n> Una nota cualquiera.");

        $this->assertSame(1, $compuesto['pendientes']);
        $this->assertSame(1, substr_count($compuesto['html'], '<blockquote class="doc-por-confirmar">'));
        $this->assertSame(1, substr_count($compuesto['html'], '<blockquote>'));
    }

    /**
     * Acuerdo con Antony (18/12/2026): lo que es interpretación mía va marcado
     * «Por confirmar» mientras se redacta, y nada marcado así llega a producción.
     */
    public function test_ningun_capitulo_se_publica_con_puntos_por_confirmar(): void
    {
        $pendientes = [];
        foreach (Manual::indice() as $capitulo) {
            if ($capitulo['pendientes'] > 0) {
                $pendientes[] = "{$capitulo['titulo']}: {$capitulo['pendientes']}";
            }
        }

        $this->assertSame([], $pendientes, 'Estos capítulos todavía tienen puntos «Por confirmar»: se confirman con Antony antes de subir.');
    }

    public function test_una_tabla_que_no_existe_no_pasa_en_silencio(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Manual::componer("## Lista\n\n[[tabla:no-existe]]");
    }
}
