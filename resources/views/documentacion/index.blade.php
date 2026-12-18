@extends('layout.master')
@section('title', 'Documentación · '.$capitulo['titulo'].($boton ? ' · '.$boton['titulo'] : ''))
@section('main-content')
    {{-- Documentación (18/12/2026): qué significa cada cosa del sistema. El texto de cada capítulo está en
         resources/documentacion/{capítulo}.md y lo arma App\Support\Documentacion\Manual.
         Sus estilos están en public/assets/scss/app/vistas/_documentacion.scss

         Misma estructura que la ficha del cliente (18/12, Antony: «la estructura de la documentación debe ser
         igual a la de editar cliente: hay un card de clientes y al dar clic va la info de clientes abajo»):
         arriba una tarjeta por capítulo y debajo, en el mismo cuadro, el capítulo elegido. Las tarjetas son
         las de la «Ruta del expediente» (clases ruta-*, de app/vistas/_clientes.scss): se ven y se comportan
         igual, también en el celular (una tira que se desliza).

         Un capítulo puede traer los BOTONES de la pantalla que explica (18/12, Antony: «agrega todos los botones
         y la documentación de cada uno»): van bajo el título, con el color que tienen en la pantalla, y el que
         se elige abre su explicación debajo ($boton; sin elegir ninguno se ve la página del capítulo). --}}
    <div class="container-fluid vista-documentacion">
        <div class="row">
            <div class="col-sm-6"><h4 class="main-title title-modules">DOCUMENTACIÓN</h4></div>
            <div class="col-sm-6 mt-sm-2">
                <ul class="breadcrumb breadcrumb-start float-sm-end">
                    <li class="d-flex">
                        <i class="ti ti-book f-s-16"></i>
                        <a href="{{ route('documentacion.index') }}" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Documentación</span></a>
                    </li>
                    @if ($boton)
                        <li class="d-flex"><a href="{{ route('documentacion.index', $capitulo['clave']) }}" class="f-s-14">{{ $capitulo['titulo'] }}</a></li>
                        <li class="d-flex active"><a class="f-s-14">{{ $boton['titulo'] }}</a></li>
                    @else
                        <li class="d-flex active"><a class="f-s-14">{{ $capitulo['titulo'] }}</a></li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-body">

                {{-- ═══ Capítulos (las tarjetas) y buscador de términos ═══ --}}
                <div class="ruta-expediente doc-ruta mb-3"
                     x-data="{
                         q: '',
                         textos: @js(array_column($buscables, 'texto')),
                         get consulta() { return this.q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim() },
                         coincide(i) { return this.textos[i].includes(this.consulta) },
                         get hallados() { return this.textos.filter(texto => texto.includes(this.consulta)).length },
                     }">
                    <div class="ruta-cabecera">
                        <span class="ruta-titulo"><span><i class="ti ti-book f-s-14"></i> Capítulos</span></span>
                        <span class="doc-buscador">
                            <label class="visually-hidden" for="doc-buscar">Buscar un término</label>
                            <i class="ti ti-search" aria-hidden="true"></i>
                            <input id="doc-buscar" type="search" class="form-control form-control-sm doc-buscar" x-model="q"
                                   placeholder="Buscar: copropietario, cesado, SIGM…" autocomplete="off">
                        </span>
                    </div>

                    {{-- Resultados: salen al escribir, sobre las tarjetas --}}
                    <ul class="doc-resultados list-unstyled" x-show="consulta !== ''" x-cloak>
                        @foreach ($buscables as $i => $buscable)
                            <li x-show="coincide({{ $i }})">
                                <a href="{{ $buscable['url'] }}" x-on:click="q = ''">
                                    {{ $buscable['titulo'] }}
                                    <small>{{ $buscable['donde'] }}</small>
                                </a>
                            </li>
                        @endforeach
                        <li class="doc-sin-resultados" x-show="hallados === 0">No hay ningún término con ese nombre. Prueba con otra palabra.</li>
                    </ul>

                    {{-- Es un <div> y no un <nav>: la plantilla fija a la izquierda toda etiqueta nav (es su menú). --}}
                    <div class="ruta-pasos" role="navigation" aria-label="Capítulos de la documentación">
                        @foreach ($indice as $otro)
                            @php
                                $abierto = $otro['clave'] === $capitulo['clave'];
                                $terminos = array_sum(array_map(
                                    fn (array $seccion): int => count($seccion['terminos']),
                                    array_merge($otro['secciones'], ...array_values(array_column($otro['botones'], 'secciones'))),
                                ));
                            @endphp
                            <a @class(['ruta-paso', 'es-actual' => $abierto]) href="{{ route('documentacion.index', $otro['clave']) }}"
                               title="{{ $otro['titulo'] }}: {{ $otro['resumen'] }}" @if ($abierto) aria-current="page" @endif>
                                <span class="ruta-num"><i class="{{ $otro['icono'] }}" aria-hidden="true"></i></span>
                                <span class="ruta-textos">
                                    <span class="ruta-nombre">{{ $otro['titulo'] }}</span>
                                    <span class="ruta-detalle">{{ $terminos }} {{ $terminos === 1 ? 'término' : 'términos' }}</span>
                                </span>
                            </a>
                        @endforeach
                    </div>

                    {{-- Anterior / Siguiente, como en la ficha; al medio, de qué trata el capítulo abierto --}}
                    <div class="ruta-aviso">
                        @if ($anterior)
                            <a class="btn btn-sm btn-outline-secondary py-1" href="{{ route('documentacion.index', $anterior['clave']) }}">
                                <i class="ti ti-arrow-left"></i> Anterior: {{ $anterior['titulo'] }}
                            </a>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-secondary py-1" disabled><i class="ti ti-arrow-left"></i> Anterior</button>
                        @endif
                        <span class="ruta-mensaje">{{ $capitulo['resumen'] }}</span>
                        @if ($siguiente)
                            <a class="btn btn-sm btn-outline-secondary py-1" href="{{ route('documentacion.index', $siguiente['clave']) }}">
                                Siguiente: {{ $siguiente['titulo'] }} <i class="ti ti-arrow-right"></i>
                            </a>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-secondary py-1" disabled>Siguiente <i class="ti ti-arrow-right"></i></button>
                        @endif
                    </div>
                </div>

                {{-- ═══ El capítulo elegido ═══ --}}
                @php($pagina = $boton ?? $capitulo)
                <div class="doc-contenido">
                    <h1 class="doc-titulo"><i class="{{ $capitulo['icono'] }}"></i> {{ $capitulo['titulo'] }}</h1>

                    @if ($capitulo['pendientes'] > 0)
                        <p class="doc-borrador">
                            <i class="ti ti-alert-triangle"></i>
                            Borrador: {{ $capitulo['pendientes'] === 1 ? 'queda 1 punto por confirmar, resaltado' : "quedan {$capitulo['pendientes']} puntos por confirmar, resaltados" }} en amarillo.
                        </p>
                    @endif

                    {{-- Los botones de la pantalla, con su mismo color: el que se elige abre su explicación debajo --}}
                    @if ($capitulo['botones'])
                        <div class="doc-botones" role="navigation" aria-label="Botones de la pantalla {{ $capitulo['titulo'] }}">
                            @foreach ($capitulo['botones'] as $otro)
                                @if (isset($otro['grupo']))
                                    @unless ($loop->first)
                                        </div>
                                    @endunless
                                    <div class="doc-botones-grupo">
                                        <span class="doc-botones-rotulo">{{ $otro['grupo'] }}:</span>
                                @endif
                                @php($elegido = $boton !== null && $boton['clave'] === $otro['clave'])
                                <a @class(['btn btn-sm', $otro['clase'], 'es-elegido' => $elegido])
                                   href="{{ route('documentacion.index', [$capitulo['clave'], $otro['clave']]) }}#explicacion" @if ($elegido) aria-current="page" @endif>
                                    <i class="{{ $otro['icono'] }}" aria-hidden="true"></i> {{ $otro['titulo'] }}
                                </a>
                                @if ($loop->last)
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    @endif

                    @if ($boton)
                        <h2 class="doc-boton-titulo" id="explicacion">
                            <span class="btn btn-sm {{ $boton['clase'] }}" aria-hidden="true"><i class="{{ $boton['icono'] }}"></i> {{ $boton['titulo'] }}</span>
                            <span class="visually-hidden">{{ $boton['titulo'] }}</span>
                            <a class="doc-volver" href="{{ route('documentacion.index', $capitulo['clave']) }}"><i class="ti ti-arrow-back-up" aria-hidden="true"></i> La pantalla {{ $capitulo['titulo'] }}</a>
                        </h2>
                    @endif

                    {{-- Las partes de la página: llevan a su título --}}
                    <div class="doc-temas" role="navigation" aria-label="Partes de esta página">
                        <span>{{ $boton ? 'Sobre este botón:' : 'En este capítulo:' }}</span>
                        @foreach ($pagina['secciones'] as $seccion)
                            <a href="#{{ $seccion['id'] }}">{{ $seccion['titulo'] }}</a>
                        @endforeach
                    </div>

                    {!! $pagina['html'] !!}
                </div>

                @if ($anterior || $siguiente)
                    <div class="doc-pasar">
                        @if ($anterior)
                            <a href="{{ route('documentacion.index', $anterior['clave']) }}"><i class="ti ti-arrow-left"></i> {{ $anterior['titulo'] }}</a>
                        @endif
                        @if ($siguiente)
                            <a class="ms-auto" href="{{ route('documentacion.index', $siguiente['clave']) }}">{{ $siguiente['titulo'] }} <i class="ti ti-arrow-right"></i></a>
                        @endif
                    </div>
                @endif
            </div>
        </div>

        {{-- El visor de los modelos de documento: lo abre cada botón «Ver» de la página --}}
        @include('documentacion._visor-modelo')
    </div>
@endsection
