<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Documentacion\Manual;
use App\Support\Documentacion\ModeloDeContrato;
use App\Support\Documentacion\ModeloDeDocumento;
use App\Support\Documentacion\ModeloDeSigm;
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

    /**
     * 18/12/2026 (Antony): la misma estructura que la ficha del cliente — una
     * tarjeta por capítulo arriba y el capítulo elegido debajo.
     */
    public function test_cada_capitulo_tiene_su_tarjeta_y_solo_la_del_abierto_va_marcada(): void
    {
        $respuesta = $this->actingAs($this->usuarioSinModulos())
            ->get(route('documentacion.index', 'documentos'))
            ->assertOk();

        foreach (array_keys(Manual::CAPITULOS) as $clave) {
            $marca = $clave === 'documentos' ? ' es-actual' : '';
            $respuesta->assertSee('class="ruta-paso'.$marca.'" href="'.route('documentacion.index', $clave).'"', false);
        }
        $respuesta->assertSee('<h2 id="como-esta-armada-la-pantalla">Cómo está armada la pantalla</h2>', false);
    }

    /**
     * 18/12/2026 (Antony): «agrega todos los botones y la documentación de cada
     * uno en documentos; incluye los contratos, no te olvides de las
     * declaraciones juradas, los anexos».
     */
    public function test_el_capitulo_documentos_trae_cada_boton_de_la_pantalla_con_su_color_y_su_pagina(): void
    {
        $respuesta = $this->actingAs($this->usuarioSinModulos())
            ->get(route('documentacion.index', 'documentos'))
            ->assertOk();

        $esperados = [
            'generar-contrato' => 'btn-doc btn-doc-contrato',
            'generar-anexo-1' => 'btn-doc btn-doc-anexo1',
            'generar-anexo-2' => 'btn-doc btn-doc-anexo2',
            'dj-propiedad' => 'btn-doc btn-doc-djprop',
            'dj-publicidad' => 'btn-doc btn-doc-djpubli',
            'imprimir' => 'btn-success',
            'pdf' => 'btn-danger',
            'word' => 'btn-primary',
            'sigm' => 'btn-doc btn-doc-sigm',
            'anular' => 'btn-outline-danger',
        ];
        $this->assertSame(array_keys($esperados), array_keys(Manual::CAPITULOS['documentos']['botones']));

        foreach ($esperados as $boton => $clase) {
            $respuesta->assertSee('<a class="btn btn-sm '.$clase.'"', false)
                ->assertSee('href="'.route('documentacion.index', ['documentos', $boton]).'#explicacion"', false);
        }
    }

    public function test_al_elegir_un_boton_su_explicacion_sale_debajo_y_solo_ese_va_marcado(): void
    {
        $respuesta = $this->actingAs($this->usuarioSinModulos())
            ->get(route('documentacion.index', ['documentos', 'generar-anexo-2']))
            ->assertOk()
            ->assertSee('class="ruta-paso es-actual" href="'.route('documentacion.index', 'documentos').'"', false)
            ->assertSee('<a class="btn btn-sm btn-doc btn-doc-anexo2 es-elegido"', false)
            ->assertSee('<h3 id="agregar-segundo-voucher">Agregar segundo voucher</h3>', false)
            ->assertDontSee('<h2 id="como-esta-armada-la-pantalla">', false);

        $this->assertSame(1, substr_count($respuesta->getContent(), 'es-elegido'));
    }

    public function test_un_boton_que_no_existe_da_404(): void
    {
        $usuario = $this->usuarioSinModulos();

        $this->actingAs($usuario)->get('/documentacion/documentos/no-existe')->assertNotFound();
        $this->actingAs($usuario)->get('/documentacion/clientes/generar-contrato')->assertNotFound();
    }

    public function test_el_buscador_encuentra_los_botones_y_lo_que_explica_cada_uno(): void
    {
        $buscables = collect(Manual::buscables(Manual::indice()))->keyBy('url');
        $anexo2 = route('documentacion.index', ['documentos', 'generar-anexo-2']);

        $this->assertSame('Generar Anexo 2', $buscables[$anexo2]['titulo']);
        $this->assertSame('Documentos › Generar Anexo 2 › El monto', $buscables["{$anexo2}#agregar-segundo-voucher"]['donde']);
        $this->assertSame('agregar segundo voucher', $buscables["{$anexo2}#agregar-segundo-voucher"]['texto']);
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
        foreach ($this->paginas() as $clave => $pagina) {
            $this->assertNotEmpty($pagina['secciones'], "«{$clave}» no tiene ninguna sección (##)");
            $this->assertStringNotContainsString('[[tabla:', $pagina['html'], "«{$clave}» dejó una tabla sin armar");
        }
    }

    /**
     * Todas las páginas de la documentación: cada capítulo y la de cada uno de
     * sus botones, con la clave con la que se escriben en un enlace
     * (`clientes`, `documentos/generar-contrato`).
     *
     * @return array<string, array{html: string, secciones: list<array<string, mixed>>}>
     */
    private function paginas(): array
    {
        $paginas = [];
        foreach (Manual::indice() as $capitulo) {
            $paginas[$capitulo['clave']] = $capitulo;
            foreach ($capitulo['botones'] as $boton) {
                $paginas["{$capitulo['clave']}/{$boton['clave']}"] = $boton;
            }
        }

        return $paginas;
    }

    public function test_los_enlaces_del_texto_llevan_a_una_pagina_y_a_un_titulo_que_existen(): void
    {
        $raiz = route('documentacion.index').'/';
        $paginas = $this->paginas();

        $anclas = [];
        foreach ($paginas as $clave => $pagina) {
            preg_match_all('/<h[23] id="([^"]+)"/', $pagina['html'], $titulos);
            $anclas[$clave] = $titulos[1];
        }

        $rotos = [];
        foreach ($paginas as $clave => $pagina) {
            preg_match_all('/<a href="([^"]*)"/', $pagina['html'], $enlaces);
            foreach ($enlaces[1] as $enlace) {
                [$destino, $ancla] = array_pad(explode('#', $enlace, 2), 2, null);
                $destino = $destino === '' ? $clave : Str::after($destino, $raiz);
                if (! isset($anclas[$destino]) || ($ancla !== null && ! in_array($ancla, $anclas[$destino], true))) {
                    $rotos[] = "{$clave} → {$enlace}";
                }
            }
        }

        $this->assertSame([], $rotos, 'Estos enlaces de la documentación no llevan a ninguna página o título.');
    }

    public function test_un_enlace_del_texto_se_escribe_desde_la_raiz_de_la_documentacion(): void
    {
        $html = Manual::componer("## Uno\n\n[Cesado](clientes#cesado), [un botón](documentos/anular) y [aquí mismo](#uno).")['html'];

        $this->assertStringContainsString('<a href="'.route('documentacion.index', 'clientes').'#cesado">', $html);
        $this->assertStringContainsString('<a href="'.route('documentacion.index', ['documentos', 'anular']).'">', $html);
        $this->assertStringContainsString('<a href="#uno">', $html);
    }

    public function test_la_lista_de_modelos_de_contrato_trae_todo_el_catalogo(): void
    {
        $html = Manual::capitulo('documentos')['botones']['generar-contrato']['html'];

        foreach (ModelosContrato::nombres() as $nombre) {
            $this->assertStringContainsString('<strong>'.Str::before($nombre, ' ').'</strong>', $html);
        }
    }

    /** 18/12/2026 (Antony): «un botón que levante los modelos con un visualizador, pero solo lectura». */
    /**
     * El catálogo va por series y trae la custodia (c.1, c.2, c.3) dentro de
     * la serie a: las listas que se leen van por el nombre, a, b y c.
     */
    public function test_las_listas_de_modelos_van_por_nombre_a_b_y_c(): void
    {
        $tabla = Str::after(Manual::capitulo('documentos')['botones']['generar-contrato']['html'], '<table');
        preg_match_all('/<strong>([a-z]\.[\d.]+)<\/strong>/', $tabla, $codigos);
        $porNombre = $codigos[1];
        usort($porNombre, 'strnatcmp');

        $this->assertCount(count(ModelosContrato::todos()), $codigos[1]);
        $this->assertSame($porNombre, $codigos[1]);
        $this->assertSame(['a', 'b', 'c'], array_values(array_unique(array_map(fn (string $codigo): string => $codigo[0], $codigos[1]))));

        // Y los contratos que nombra cada caso de los textos del SIGM.
        foreach (array_keys(ModeloDeSigm::TEXTOS) as $texto) {
            foreach (ModeloDeSigm::modelos($texto) as $caso) {
                $porNombre = $caso['contratos'];
                usort($porNombre, 'strnatcmp');
                $this->assertSame($porNombre, $caso['contratos'], "{$texto}: {$caso['nombre']}");
            }
        }
        $this->assertSame(['a.1', 'a.1.1', 'a.1.4', 'a.1.4.1', 'b.1', 'b.1.1', 'c.1'], ModeloDeSigm::modelos('resumen-de-cancelacion')['a1']['contratos']);
    }

    /**
     * Quién firma, garantía, vehículos y depósito llevan un punto de color,
     * uno por opción. Una opción sin color propio saldría con el punto gris
     * de la base, igual que cualquier otra sin color: dejaría de distinguirse.
     */
    public function test_cada_opcion_de_las_tablas_de_modelos_lleva_su_punto_de_color_propio(): void
    {
        $botones = Manual::capitulo('documentos')['botones'];
        $estilos = $this->estilosDeLasVistas('documentacion');

        preg_match_all('/class="doc-opcion doc-opcion-([a-z0-9-]+)">([^<]+)</', $botones['generar-contrato']['html'].$botones['sigm']['html'], $etiquetas, PREG_SET_ORDER);
        $opciones = array_column($etiquetas, 2, 1);

        // Las de la lista de contratos (4 de quién firma, 3 de garantía, 5 de vehículos y 3 de depósito) y las
        // dos del resumen de cancelación del SIGM.
        $this->assertCount(17, $opciones);
        $this->assertSame('Con GPS', $opciones['garantia-gps']);
        $this->assertSame('Uno futuro y uno presente', $opciones['vehiculos-futuro-presente']);

        $colores = [];
        foreach (array_keys($opciones) as $clave) {
            $this->assertSame(1, preg_match('/\.doc-opcion-'.preg_quote($clave, '/').'::before\s*\{\s*(background-(?:color|image):[^;]+);/', $estilos, $regla), "la opción «{$clave}» no tiene color");
            $colores[Str::before($clave, '-')][] = $regla[1];
        }
        foreach ($colores as $columna => $deLaColumna) {
            $this->assertSame($deLaColumna, array_unique($deLaColumna), "dos opciones de «{$columna}» llevan el mismo color");
        }
    }

    public function test_cada_modelo_de_la_lista_lleva_su_boton_para_verlo(): void
    {
        $html = Manual::capitulo('documentos')['botones']['generar-contrato']['html'];

        foreach (array_keys(ModelosContrato::todos()) as $clave) {
            $this->assertStringContainsString(
                'direccion: '.Js::from(route('documentacion.modelo-contrato', $clave)),
                $html,
                "el modelo «{$clave}» no tiene su botón «Ver»",
            );
        }
    }

    /** Los anexos y las declaraciones juradas también: cada modelo de cada uno, con su «Ver». */
    public function test_cada_modelo_de_anexo_y_de_declaracion_jurada_lleva_su_boton_para_verlo(): void
    {
        $botones = Manual::capitulo('documentos')['botones'];
        $donde = ['anexo-1' => 'generar-anexo-1', 'anexo-2' => 'generar-anexo-2', 'dj-propiedad' => 'dj-propiedad', 'dj-publicidad' => 'dj-publicidad'];
        $this->assertSame(array_keys($donde), array_keys(ModeloDeDocumento::DOCUMENTOS));

        foreach ($donde as $documento => $boton) {
            $this->assertNotEmpty(ModeloDeDocumento::modelos($documento));

            foreach (array_keys(ModeloDeDocumento::modelos($documento)) as $modelo) {
                $this->assertStringContainsString(
                    'direccion: '.Js::from(route('documentacion.modelo-documento', [$documento, $modelo])),
                    $botones[$boton]['html'],
                    "el modelo «{$modelo}» de «{$documento}» no tiene su botón «Ver»",
                );
            }
        }
    }

    /** Las declaraciones salen de los modelos que el área tiene hoy: uno nuevo aparece solo en la lista. */
    public function test_la_lista_de_declaraciones_trae_cada_modelo_vigente_del_area(): void
    {
        $cuerpos = fn (string $cual): int => count(glob(resource_path("views/documentos/pdf/declaraciones/v2/{$cual}-*.blade.php")));

        $this->assertCount($cuerpos('propiedad'), ModeloDeDocumento::modelos('dj-propiedad'));
        $this->assertCount($cuerpos('publicidad'), ModeloDeDocumento::modelos('dj-publicidad'));
    }

    public function test_ver_un_modelo_de_anexo_o_de_declaracion_lo_abre_cualquier_usuario(): void
    {
        $usuario = $this->usuarioSinModulos();

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-documento', ['anexo-1', 'dos-vehiculos']))
            ->assertOk()
            ->assertSee('CRONOGRAMA DE PAGO')
            ->assertSee('<span class="variable">[PLACA 2]</span>', false)
            ->assertSee('<span class="variable">S/ [VALOR DEL VEHÍCULO 1]</span>', false)
            ->assertSee('<span class="variable">[TOTAL A PAGAR]</span>', false);

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-documento', ['anexo-2', 'dos-comprobantes']))
            ->assertOk()
            ->assertSee('CONSTANCIA DE ENTREGA DEL MONTO DE LA OBLIGACIÓN PRINCIPAL')
            ->assertSee('[FOTO DEL COMPROBANTE]');

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-documento', ['dj-propiedad', 'dos-futuro-presente']))
            ->assertOk()
            ->assertSee('DECLARACIÓN JURADA DE PROPIEDAD')
            ->assertSee('<span class="variable">[PLACA DEL BIEN FUTURO]</span>', false)
            ->assertSee('<span class="variable">[NOMBRES Y APELLIDOS 2]</span>', false);
    }

    public function test_un_modelo_de_documento_pide_sesion_y_si_no_existe_da_404(): void
    {
        $this->get(route('documentacion.modelo-documento', ['anexo-1', 'un-deudor']))->assertRedirect(route('login'));

        $usuario = $this->usuarioSinModulos();
        $this->actingAs($usuario)->get(route('documentacion.modelo-documento', ['anexo-1', 'no-existe']))->assertNotFound();
        $this->actingAs($usuario)->get(route('documentacion.modelo-documento', ['anexo-9', 'un-deudor']))->assertNotFound();
        // Un modelo de declaración que existe para la de propiedad pero no para la de publicidad.
        $this->actingAs($usuario)->get(route('documentacion.modelo-documento', ['dj-publicidad', 'uno-futuro']))->assertNotFound();
    }

    public function test_cada_texto_del_sigm_lleva_su_boton_para_verlo_en_la_pagina_del_boton(): void
    {
        $pagina = $this->actingAs($this->usuarioSinModulos())->get(route('documentacion.index', ['documentos', 'sigm']))->assertOk();

        foreach (array_keys(ModeloDeSigm::TEXTOS) as $texto) {
            $this->assertNotEmpty(ModeloDeSigm::modelos($texto));

            foreach (array_keys(ModeloDeSigm::modelos($texto)) as $modelo) {
                $pagina->assertSee('direccion: '.Js::from(route('documentacion.modelo-sigm', [$texto, $modelo])), false);
            }
        }
    }

    /**
     * Un contrato en custodia no tiene correo previo ni resumen de
     * constitución (el área no los ha entregado), pero sí cancelación: la
     * lista no puede ofrecer un «Ver» de un texto que la pantalla no genera.
     */
    public function test_los_textos_del_sigm_se_listan_solo_para_los_contratos_que_los_tienen(): void
    {
        $contratos = fn (string $texto): array => array_merge(...array_values(array_column(ModeloDeSigm::modelos($texto), 'contratos')));
        $todos = array_map(fn (array $modelo): string => Str::before($modelo['nombre'], ' '), array_values(ModelosContrato::todos()));

        $this->assertEqualsCanonicalizing($todos, $contratos('resumen-de-cancelacion'));

        foreach (['correo-previo', 'resumen-de-constitucion'] as $texto) {
            $conTexto = $contratos($texto);
            $this->assertContains('a.1', $conTexto);
            $this->assertContains('b.3.2', $conTexto);
            $this->assertSame([], array_values(array_filter($conTexto, fn (string $nombre): bool => str_starts_with($nombre, 'c.'))));
            $this->assertSame($conTexto, array_unique($conTexto));
        }
    }

    public function test_ver_un_texto_del_sigm_lo_abre_cualquier_usuario(): void
    {
        $usuario = $this->usuarioSinModulos();

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-sigm', ['correo-previo', 'a15']))
            ->assertOk()
            ->assertSee('pre-constitución del bien futuro y de constitución del bien presente')
            ->assertSee('PLACAS N° <span class="variable">[PLACA DEL BIEN FUTURO]</span> y N° <span class="variable">[PLACA DEL BIEN PRESENTE]</span>', false)
            ->assertSee('<span class="variable">[CORREO ELECTRÓNICO DEL CLIENTE]</span>', false)
            ->assertSee('[USUARIA DEL SIGM: NOMBRES Y APELLIDOS]');

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-sigm', ['resumen-de-constitucion', 'b32']))
            ->assertOk()
            ->assertSee('Descripción de cláusula del contrato')
            ->assertSee('LOS DEUDORES OTORGAN PODER')
            ->assertSee('<span class="variable">S/ [VALOR DEL VEHÍCULO 2] ([EN LETRAS] SOLES)</span>', false)
            ->assertSee('DE FECHA <span class="variable">[FECHA DEL CONTRATO]</span>', false);

        $this->actingAs($usuario)
            ->get(route('documentacion.modelo-sigm', ['resumen-de-cancelacion', 'a42']))
            ->assertOk()
            ->assertSee('Descripción de otros')
            ->assertSee('EL DEUDOR <span class="variable">[RAZÓN SOCIAL]</span> HA CUMPLIDO', false)
            ->assertSee('FORMULARIO N° <span class="variable">[N.° DE FORMULARIO]</span>', false)
            ->assertSee('DE FECHA <span class="variable">[FECHA DE INSCRIPCIÓN]</span>', false);
    }

    public function test_un_texto_del_sigm_pide_sesion_y_si_no_existe_da_404(): void
    {
        $this->get(route('documentacion.modelo-sigm', ['correo-previo', 'a1']))->assertRedirect(route('login'));

        $usuario = $this->usuarioSinModulos();
        $this->actingAs($usuario)->get(route('documentacion.modelo-sigm', ['correo-previo', 'no-existe']))->assertNotFound();
        $this->actingAs($usuario)->get(route('documentacion.modelo-sigm', ['otro-texto', 'a1']))->assertNotFound();
        // El contrato en custodia existe, pero no tiene correo previo.
        $this->actingAs($usuario)->get(route('documentacion.modelo-sigm', ['correo-previo', 'a16']))->assertNotFound();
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
        $deNadie = collect(Arr::dot(Arr::only(config('documentos'), ['acreedor', 'apoderada', 'usuaria_sigm', 'representantes_ejecucion', 'whatsapp_gps', 'publicidad'])))
            ->filter(fn ($valor, string $clave) => filled($valor) && preg_match('/(^whatsapp_gps|nombre|dni|domicilio|correo|celular|partida_poder|titular|ruc)$/', $clave))
            ->all();
        $this->assertNotEmpty($deNadie);

        foreach ($this->modelos() as $clave => $html) {
            foreach ($deNadie as $dato => $valor) {
                $this->assertStringNotContainsStringIgnoringCase((string) $valor, $html, "el modelo «{$clave}» muestra el dato «{$dato}» de la empresa");
            }
            $this->assertDoesNotMatchRegularExpression('/\d+ CON \d\d\/100|\bDEL (?:19|20)\d\d\b|<span class="variable">(?:S\/ )?[\d.,]+<\/span>/', $html, "el modelo «{$clave}» dejó una cifra o una fecha inventada");
            // Ni un DNI, un RUC, un teléfono o un número de cuenta: nada con seis cifras seguidas en lo que se lee.
            $this->assertDoesNotMatchRegularExpression('/\d{6,}/', strip_tags((string) preg_replace('/<(style|title)\b.*?<\/\1>/s', '', $html)), "el modelo «{$clave}» muestra un número largo");
        }
    }

    /**
     * Todos los modelos que abre un «Ver»: los 48 contratos, los de los
     * anexos y las declaraciones juradas y los textos del SIGM.
     *
     * @return iterable<string, string> nombre => el documento (HTML)
     */
    private function modelos(): iterable
    {
        foreach (array_keys(ModelosContrato::todos()) as $clave) {
            yield "contrato {$clave}" => ModeloDeContrato::html($clave);
        }
        foreach (array_keys(ModeloDeDocumento::DOCUMENTOS) as $documento) {
            foreach (array_keys(ModeloDeDocumento::modelos($documento)) as $modelo) {
                yield "{$documento} {$modelo}" => ModeloDeDocumento::html($documento, $modelo);
            }
        }
        foreach (array_keys(ModeloDeSigm::TEXTOS) as $texto) {
            foreach (array_keys(ModeloDeSigm::modelos($texto)) as $modelo) {
                yield "sigm {$texto} {$modelo}" => ModeloDeSigm::html($texto, $modelo);
            }
        }
    }

    public function test_el_modelo_es_un_documento_para_leer_sin_nada_que_editar(): void
    {
        foreach ($this->modelos() as $clave => $html) {
            $this->assertDoesNotMatchRegularExpression(
                '/<(?:form|input|textarea|select|button|script)\b|contenteditable/i',
                $html,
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
