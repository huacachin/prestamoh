<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Documentacion\Manual;
use App\Support\Documentacion\ModeloDeContrato;
use App\Support\Documentos\ModelosContrato;
use App\Support\TiposCredito;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Js;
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

    /** 18/12/2026 (Antony): «un botón que levante los modelos con un visualizador, pero solo lectura». */
    public function test_cada_modelo_de_la_lista_lleva_su_boton_para_verlo(): void
    {
        $html = Manual::capitulo('contratos')['html'];

        foreach (array_keys(ModelosContrato::todos()) as $clave) {
            $this->assertStringContainsString(
                'direccion = '.Js::from(route('documentacion.modelo-contrato', $clave)),
                $html,
                "el modelo «{$clave}» no tiene su botón «Ver»",
            );
        }
    }

    public function test_ver_un_modelo_lo_abre_cualquier_usuario_con_el_texto_de_ese_modelo(): void
    {
        $this->actingAs($this->usuarioSinModulos())
            ->get(route('documentacion.modelo-contrato', 'a151'))
            ->assertOk()
            ->assertSee('CONSTITUCIÓN DE GARANTÍA MOBILIARIA SOBRE BIEN FUTURO Y BIEN PRESENTE')
            ->assertSee('A NOMBRE DE <span class="variable">[NOMBRES Y APELLIDOS DEL TERCERO]</span>', false)
            ->assertSee('<span class="variable">[PLACA]</span>', false);
    }

    public function test_un_modelo_sin_iniciar_sesion_manda_al_login(): void
    {
        $this->get(route('documentacion.modelo-contrato', 'a1'))->assertRedirect(route('login'));
    }

    public function test_un_modelo_que_no_existe_da_404(): void
    {
        $this->actingAs($this->usuarioSinModulos())
            ->get(route('documentacion.modelo-contrato', 'z9'))
            ->assertNotFound();
    }

    /**
     * La Documentación la abre cualquier usuario: el modelo no puede traer los
     * nombres, documentos ni domicilios que el contrato lleva fijos (acreedor,
     * apoderada, usuaria del SIGM, representantes), ni un importe, una fecha o
     * un número de cuotas inventado que parezca de un contrato de verdad.
     */
    public function test_ningun_modelo_trae_datos_de_personas_ni_cifras_inventadas(): void
    {
        $deNadie = collect(Arr::dot(Arr::only(config('documentos'), ['acreedor', 'apoderada', 'usuaria_sigm', 'representantes_ejecucion', 'whatsapp_gps'])))
            ->filter(fn ($valor, string $clave) => filled($valor) && preg_match('/(^whatsapp_gps|nombre|dni|domicilio|correo|celular|partida_poder)$/', $clave))
            ->all();
        $this->assertNotEmpty($deNadie);

        foreach (array_keys(ModelosContrato::todos()) as $clave) {
            $html = ModeloDeContrato::html($clave);

            foreach ($deNadie as $dato => $valor) {
                $this->assertStringNotContainsStringIgnoringCase((string) $valor, $html, "el modelo «{$clave}» muestra el dato «{$dato}» de la empresa");
            }
            $this->assertDoesNotMatchRegularExpression('/\d+ CON \d\d\/100|\bDEL (?:19|20)\d\d\b|<span class="variable">\d+<\/span>/', $html, "el modelo «{$clave}» dejó una cifra o una fecha inventada");
        }
    }

    public function test_el_modelo_es_un_documento_para_leer_sin_nada_que_editar(): void
    {
        foreach (['a1', 'a36', 'a451', 'b31'] as $clave) {
            $this->assertDoesNotMatchRegularExpression(
                '/<(?:form|input|textarea|select|button|script)\b|contenteditable/i',
                ModeloDeContrato::html($clave),
                "el modelo «{$clave}» trae algo con lo que se puede escribir o enviar",
            );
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
