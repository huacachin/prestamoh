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
     * @var array<string, array{titulo: string, icono: string, resumen: string}>
     */
    public const CAPITULOS = [
        'clientes' => [
            'titulo' => 'Clientes',
            'icono' => 'ti ti-users',
            'resumen' => 'Quién es quién en la ficha: titular, empresa, copropietario, cesado, y qué significa cada «T. Crédito».',
        ],
        'contratos' => [
            'titulo' => 'Contratos',
            'icono' => 'ti ti-file-certificate',
            'resumen' => 'Qué es el contrato de garantía, qué decisiones definen su modelo y cómo se lee el nombre de cada uno.',
        ],
        'proceso-del-contrato' => [
            'titulo' => 'Proceso del contrato',
            'icono' => 'ti ti-route',
            'resumen' => 'Los pasos del expediente, para qué sirve cada documento (contrato, anexos, declaraciones juradas) y la inscripción en el SIGM.',
        ],
    ];

    /**
     * Tablas que se arman con los catálogos del sistema: nombre que se escribe
     * en `[[tabla:nombre]]` => vista que la dibuja.
     *
     * @var array<string, string>
     */
    public const TABLAS = [
        'tipos-credito' => 'documentacion.tablas.tipos-credito',
        'modelos-contrato' => 'documentacion.tablas.modelos-contrato',
        'pasos-expediente' => 'documentacion.tablas.pasos-expediente',
        'documentos-expediente' => 'documentacion.tablas.documentos-expediente',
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

    /**
     * Un capítulo listo para mostrar.
     *
     * @return array{clave: string, titulo: string, icono: string, resumen: string, html: string, pendientes: int, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}
     */
    public static function capitulo(string $capitulo): array
    {
        if (! self::existe($capitulo)) {
            throw new InvalidArgumentException("La documentación no tiene el capítulo «{$capitulo}».");
        }

        return ['clave' => $capitulo] + self::CAPITULOS[$capitulo] + self::componer((string) file_get_contents(self::archivo($capitulo)));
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
     * capítulo, con la dirección que lleva hasta él. `texto` es el título sin
     * mayúsculas ni tildes, que es como se compara lo que se escribe.
     *
     * @param  list<array{clave: string, titulo: string, secciones: list<array{id: string, titulo: string, terminos: list<array{id: string, titulo: string}>}>}>  $indice
     * @return list<array{titulo: string, donde: string, url: string, texto: string}>
     */
    public static function buscables(array $indice): array
    {
        $buscables = [];
        foreach ($indice as $capitulo) {
            $url = route('documentacion.index', $capitulo['clave']);
            foreach ($capitulo['secciones'] as $seccion) {
                $buscables[] = ['titulo' => $seccion['titulo'], 'donde' => $capitulo['titulo'], 'url' => "{$url}#{$seccion['id']}"];
                foreach ($seccion['terminos'] as $termino) {
                    $buscables[] = ['titulo' => $termino['titulo'], 'donde' => "{$capitulo['titulo']} › {$seccion['titulo']}", 'url' => "{$url}#{$termino['id']}"];
                }
            }
        }

        return array_map(fn (array $buscable): array => $buscable + ['texto' => Str::lower(Str::ascii($buscable['titulo']))], $buscables);
    }

    /** Dónde está escrito el capítulo. */
    public static function archivo(string $capitulo): string
    {
        return resource_path("documentacion/{$capitulo}.md");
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

        return view(self::TABLAS[$nombre])->render();
    }
}
