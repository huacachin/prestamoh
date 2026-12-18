<?php

namespace App\Support\Documentacion;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Documentación del sistema (18/12/2026, Antony): la opción «Documentación»
 * del menú. No explica cómo se usa cada pantalla sino QUÉ SIGNIFICA cada cosa:
 * qué tipos de cliente hay, qué modelos de contrato, para qué sirve cada
 * documento del expediente. La ve cualquier usuario.
 *
 * El texto de cada capítulo es un archivo Markdown de resources/documentacion/
 * (`## Sección`, `### Término`); de sus títulos salen el índice y el buscador.
 *
 * Un capítulo puede tener BOTONES (18/12, Antony: «agrega todos los botones y
 * la documentación de cada uno»): los de la pantalla que explica, con su mismo
 * aspecto. Cada botón es una página más (resources/documentacion/{capítulo}/
 * {botón}.md) que se abre debajo de los botones al elegirlo.
 *
 * Un enlace del texto se escribe desde la raíz de la documentación
 * (`clientes#cesado`, `documentos/generar-contrato#bien-futuro`) o, si va a un
 * título de la misma página, solo con su ancla (`#cesado`).
 *
 * Lo que es una LISTA del sistema no se copia a mano: el capítulo pone una
 * línea `[[tabla:nombre]]` y aquí se cambia por la tabla armada con el mismo
 * catálogo que usa el sistema, así no queda desactualizada cuando se agrega un
 * modelo de contrato o un tipo de crédito.
 *
 * Un párrafo que empieza con `> **Por confirmar:**` es un punto que el área
 * todavía no confirma: sale resaltado en amarillo y el capítulo avisa cuántos
 * le quedan. A producción no debe llegar ninguno.
 */
final class Manual
{
    /**
     * Los capítulos, en el orden del índice. La clave es el nombre del archivo
     * (resources/documentacion/{clave}.md) y lo que va en la dirección.
     *
     * `botones`: los de la pantalla, en su orden; `clase` es la del botón de
     * verdad (su color) y `grupo` abre un renglón nuevo con ese rótulo.
     *
     * @var array<string, array{titulo: string, icono: string, resumen: string, botones?: array<string, array{titulo: string, icono: string, clase: string, grupo?: string}>}>
     */
    public const CAPITULOS = [
        'clientes' => [
            'titulo' => 'Clientes',
            'icono' => 'ti ti-users',
            'resumen' => 'Quién es quién en la ficha: titular, empresa, copropietario, cesado, y qué significa cada «T. Crédito».',
        ],
        'documentos' => [
            'titulo' => 'Documentos',
            'icono' => 'ti ti-files',
            'resumen' => 'Cada botón de la pantalla Documentos: qué genera —contrato, anexos, declaraciones juradas— y para qué sirven Imprimir, PDF, Word, SIGM y Anular.',
            'botones' => [
                'generar-contrato' => ['titulo' => 'Generar Contrato', 'icono' => 'ti ti-file-plus', 'clase' => 'btn-doc btn-doc-contrato', 'grupo' => 'Para generar'],
                'generar-anexo-1' => ['titulo' => 'Generar Anexo 1', 'icono' => 'ti ti-file-plus', 'clase' => 'btn-doc btn-doc-anexo1'],
                'generar-anexo-2' => ['titulo' => 'Generar Anexo 2', 'icono' => 'ti ti-file-plus', 'clase' => 'btn-doc btn-doc-anexo2'],
                'dj-propiedad' => ['titulo' => 'DJ Propiedad', 'icono' => 'ti ti-file-certificate', 'clase' => 'btn-doc btn-doc-djprop'],
                'dj-publicidad' => ['titulo' => 'DJ Publicidad', 'icono' => 'ti ti-speakerphone', 'clase' => 'btn-doc btn-doc-djpubli'],
                'imprimir' => ['titulo' => 'Imprimir', 'icono' => 'ti ti-printer', 'clase' => 'btn-success', 'grupo' => 'En cada documento'],
                'pdf' => ['titulo' => 'PDF', 'icono' => 'ti ti-file-description', 'clase' => 'btn-danger'],
                'word' => ['titulo' => 'Word', 'icono' => 'ti ti-file-text', 'clase' => 'btn-primary'],
                'sigm' => ['titulo' => 'SIGM', 'icono' => 'ti ti-circle-check-filled', 'clase' => 'btn-doc btn-doc-sigm'],
                'anular' => ['titulo' => 'Anular', 'icono' => 'ti ti-ban', 'clase' => 'btn-outline-danger'],
            ],
        ],
        'proceso-del-contrato' => [
            'titulo' => 'Proceso del contrato',
            'icono' => 'ti ti-route',
            'resumen' => 'Los pasos del expediente, en qué orden van los documentos y la inscripción en el SIGM.',
        ],
    ];

    /**
     * Tablas que se arman con los catálogos del sistema: nombre que se escribe
     * en `[[tabla:nombre]]` => vista que la dibuja y, si los pide, sus datos.
     *
     * @var array<string, array{0: string, 1?: array<string, mixed>}>
     */
    public const TABLAS = [
        'tipos-credito' => ['documentacion.tablas.tipos-credito'],
        'modelos-contrato' => ['documentacion.tablas.modelos-contrato'],
        'modelos-anexo-1' => ['documentacion.tablas.modelos-documento', ['documento' => 'anexo-1']],
        'modelos-anexo-2' => ['documentacion.tablas.modelos-documento', ['documento' => 'anexo-2']],
        'modelos-dj-propiedad' => ['documentacion.tablas.modelos-documento', ['documento' => 'dj-propiedad']],
        'modelos-dj-publicidad' => ['documentacion.tablas.modelos-documento', ['documento' => 'dj-publicidad']],
        'modelos-sigm-constitucion' => ['documentacion.tablas.modelos-sigm', ['textos' => ['correo-previo', 'resumen-de-constitucion']]],
        'modelos-sigm-cancelacion' => ['documentacion.tablas.modelos-sigm', ['textos' => ['resumen-de-cancelacion']]],
        'pasos-expediente' => ['documentacion.tablas.pasos-expediente'],
        'documentos-expediente' => ['documentacion.tablas.documentos-expediente'],
    ];

    /** El capítulo con el que abre la documentación. */
    public static function primero(): string
    {
        return array_key_first(self::CAPITULOS);
    }

    public static function existe(string $capitulo): bool
    {
        return isset(self::CAPITULOS[$capitulo]);
    }

    /** ¿El capítulo tiene ese botón? */
    public static function tieneBoton(string $capitulo, string $boton): bool
    {
        return isset(self::CAPITULOS[$capitulo]['botones'][$boton]);
    }

    /**
     * Un capítulo listo para mostrar, con la página de cada uno de sus
     * botones. `pendientes` cuenta los puntos por confirmar de todo el
     * capítulo: los suyos y los de sus botones.
     *
     * @return array{clave: string, titulo: string, icono: string, resumen: string, html: string, pendientes: int, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>, botones: array<string, array{clave: string, titulo: string, icono: string, clase: string, grupo?: string, html: string, pendientes: int, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}>}
     */
    public static function capitulo(string $capitulo): array
    {
        if (! self::existe($capitulo)) {
            throw new InvalidArgumentException("La documentación no tiene el capítulo «{$capitulo}».");
        }

        $botones = [];
        foreach (self::CAPITULOS[$capitulo]['botones'] ?? [] as $clave => $boton) {
            $botones[$clave] = ['clave' => $clave] + $boton + self::componer((string) file_get_contents(self::archivo($capitulo, $clave)));
        }

        $pagina = self::componer((string) file_get_contents(self::archivo($capitulo)));
        $pagina['pendientes'] += array_sum(array_column($botones, 'pendientes'));

        return ['clave' => $capitulo, 'botones' => $botones] + self::CAPITULOS[$capitulo] + $pagina;
    }

    /**
     * El texto de un capítulo (Markdown) convertido en lo que se muestra: el
     * HTML con sus anclas, tablas y puntos por confirmar ya resueltos, cuántos
     * puntos quedan por confirmar y las secciones con sus términos.
     *
     * @return array{html: string, pendientes: int, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}
     */
    public static function componer(string $markdown): array
    {
        $html = Str::markdown($markdown, ['html_input' => 'allow', 'allow_unsafe_links' => false]);

        [$html, $secciones] = self::conAnclas($html);
        $html = (string) preg_replace_callback('/<a href="([^"#:\/][^":]*)"/', fn (array $enlace): string => '<a href="'.route('documentacion.index').'/'.$enlace[1].'"', $html);
        $html = (string) preg_replace('/<blockquote>(\s*<p><strong>Por confirmar)/', '<blockquote class="doc-por-confirmar">$1', $html, -1, $pendientes);
        $html = (string) preg_replace('/<table>(.*?)<\/table>/s', '<div class="table-responsive"><table class="table table-sm table-bordered doc-tabla">$1</table></div>', $html);
        $html = (string) preg_replace_callback('/<p>\[\[tabla:([a-z0-9-]+)\]\]<\/p>/', fn (array $marca): string => self::tabla($marca[1]), $html);

        return ['html' => $html, 'pendientes' => $pendientes, 'secciones' => $secciones];
    }

    /**
     * Todos los capítulos con sus secciones y términos, para el índice y el
     * buscador.
     *
     * @return list<array{clave: string, titulo: string, icono: string, resumen: string, html: string, pendientes: int, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}>
     */
    public static function indice(): array
    {
        return array_map(self::capitulo(...), array_keys(self::CAPITULOS));
    }

    /**
     * Todo lo que encuentra el buscador: cada sección y cada término de cada
     * capítulo, y cada botón con los suyos, con la dirección que lleva hasta
     * él. `texto` es el título sin mayúsculas ni tildes, que es como se
     * compara lo que se escribe.
     *
     * @param  list<array{clave: string, titulo: string, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>, botones: array<string, array{clave: string, titulo: string, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}>}>  $indice
     * @return list<array{titulo: string, donde: string, url: string, texto: string}>
     */
    public static function buscables(array $indice): array
    {
        $buscables = [];
        foreach ($indice as $capitulo) {
            array_push($buscables, ...self::buscablesDe($capitulo['secciones'], $capitulo['titulo'], route('documentacion.index', $capitulo['clave'])));

            foreach ($capitulo['botones'] as $boton) {
                $url = route('documentacion.index', [$capitulo['clave'], $boton['clave']]);
                $buscables[] = ['titulo' => $boton['titulo'], 'donde' => "{$capitulo['titulo']} › Botón", 'url' => $url];
                array_push($buscables, ...self::buscablesDe($boton['secciones'], "{$capitulo['titulo']} › {$boton['titulo']}", $url));
            }
        }

        return array_map(fn (array $buscable): array => $buscable + ['texto' => Str::lower(Str::ascii($buscable['titulo']))], $buscables);
    }

    /**
     * Las secciones y los términos de una página, como los lista el buscador.
     *
     * @param  list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>  $secciones
     * @return list<array{titulo: string, donde: string, url: string}>
     */
    private static function buscablesDe(array $secciones, string $donde, string $url): array
    {
        $buscables = [];
        foreach ($secciones as $seccion) {
            $buscables[] = ['titulo' => $seccion['titulo'], 'donde' => $donde, 'url' => "{$url}#{$seccion['id']}"];
            foreach ($seccion['terminos'] as $termino) {
                $buscables[] = ['titulo' => $termino['titulo'], 'donde' => "{$donde} › {$seccion['titulo']}", 'url' => "{$url}#{$termino['id']}"];
            }
        }

        return $buscables;
    }

    /** Dónde está escrito el capítulo o, si se pide, la página de uno de sus botones. */
    public static function archivo(string $capitulo, ?string $boton = null): string
    {
        return resource_path('documentacion/'.$capitulo.($boton === null ? '' : "/{$boton}").'.md');
    }

    /**
     * Pone un ancla a cada sección (`##`) y a cada término (`###`) para poder
     * enlazarlos, y devuelve la lista con la que se arma el índice.
     *
     * @return array{0: string, 1: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}
     */
    private static function conAnclas(string $html): array
    {
        $secciones = [];
        $usadas = [];

        $html = (string) preg_replace_callback('/<h([23])>(.*?)<\/h\1>/s', function (array $titular) use (&$secciones, &$usadas): string {
            [, $nivel, $contenido] = $titular;
            $titulo = html_entity_decode(trim(strip_tags($contenido)), ENT_QUOTES | ENT_HTML5);
            $base = Str::slug($titulo) ?: 'apartado';
            $ancla = $base;
            for ($vez = 2; isset($usadas[$ancla]); $vez++) {
                $ancla = "{$base}-{$vez}";
            }
            $usadas[$ancla] = true;

            if ($nivel === '2') {
                $secciones[] = ['id' => $ancla, 'titulo' => $titulo, 'terminos' => []];
            } elseif ($secciones !== []) {
                $secciones[array_key_last($secciones)]['terminos'][] = ['id' => $ancla, 'titulo' => $titulo];
            }

            return "<h{$nivel} id=\"{$ancla}\">{$contenido}</h{$nivel}>";
        }, $html);

        return [$html, $secciones];
    }

    private static function tabla(string $nombre): string
    {
        if (! isset(self::TABLAS[$nombre])) {
            throw new InvalidArgumentException("La documentación no tiene la tabla «{$nombre}».");
        }

        return view(self::TABLAS[$nombre][0], self::TABLAS[$nombre][1] ?? [])->render();
    }
}
