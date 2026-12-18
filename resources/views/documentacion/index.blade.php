@extends('layout.master')
@section('title', 'Documentación · '.$capitulo['titulo'])
@section('main-content')
    {{-- Documentación (18/12/2026): qué significa cada cosa del sistema. El texto de cada capítulo está en
         resources/documentacion/{capítulo}.md y lo arma App\Support\Documentacion\Manual.
         Sus estilos están en public/assets/scss/app/vistas/_documentacion.scss --}}
    <div class="container-fluid vista-documentacion">
        <div class="row">
            <div class="col-sm-6"><h4 class="main-title title-modules">DOCUMENTACIÓN</h4></div>
            <div class="col-sm-6 mt-sm-2">
                <ul class="breadcrumb breadcrumb-start float-sm-end">
                    <li class="d-flex">
                        <i class="ti ti-book f-s-16"></i>
                        <a href="{{ route('documentacion.index') }}" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Documentación</span></a>
                    </li>
                    <li class="d-flex active"><a class="f-s-14">{{ $capitulo['titulo'] }}</a></li>
                </ul>
            </div>
        </div>

        <div class="row g-3">
            {{-- ═══ Índice y buscador ═══ --}}
            <div class="col-lg-4 col-xl-3 doc-columna-indice">
                <div class="card doc-indice"
                     x-data="{
                         q: '',
                         textos: @js(array_column($buscables, 'texto')),
                         get consulta() { return this.q.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').trim() },
                         coincide(i) { return this.textos[i].includes(this.consulta) },
                         get hallados() { return this.textos.filter(texto => texto.includes(this.consulta)).length },
                     }">
                    <div class="card-body">
                        <label class="form-label mb-1 small fw-semibold" for="doc-buscar">Buscar un término</label>
                        <input id="doc-buscar" type="search" class="form-control form-control-sm doc-buscar" x-model="q"
                               placeholder="Copropietario, cesado, SIGM…" autocomplete="off">

                        {{-- Resultados: salen al escribir, en lugar del índice --}}
                        <ul class="doc-resultados list-unstyled mb-0" x-show="consulta !== ''" x-cloak>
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

                        {{-- Índice: los capítulos y, del que está abierto, sus secciones --}}
                        {{-- Es un <div> y no un <nav>: la plantilla fija a la izquierda toda etiqueta nav (es su menú). --}}
                        <div class="doc-capitulos" x-show="consulta === ''" role="navigation" aria-label="Capítulos de la documentación">
                            @foreach ($indice as $otro)
                                <a @class(['doc-capitulo', 'activo' => $otro['clave'] === $capitulo['clave']])
                                   href="{{ route('documentacion.index', $otro['clave']) }}">
                                    <i class="{{ $otro['icono'] }}"></i> {{ $otro['titulo'] }}
                                </a>
                                @if ($otro['clave'] === $capitulo['clave'])
                                    <ul class="doc-secciones list-unstyled">
                                        @foreach ($otro['secciones'] as $seccion)
                                            <li><a href="#{{ $seccion['id'] }}">{{ $seccion['titulo'] }}</a></li>
                                        @endforeach
                                    </ul>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            {{-- ═══ El capítulo ═══ --}}
            <div class="col-lg-8 col-xl-9 doc-columna-contenido">
                <div class="card">
                    <div class="card-body doc-contenido">
                        <h1 class="doc-titulo"><i class="{{ $capitulo['icono'] }}"></i> {{ $capitulo['titulo'] }}</h1>
                        <p class="doc-resumen">{{ $capitulo['resumen'] }}</p>

                        @if ($capitulo['pendientes'] > 0)
                            <p class="doc-borrador">
                                <i class="ti ti-alert-triangle"></i>
                                Borrador: {{ $capitulo['pendientes'] === 1 ? 'queda 1 punto por confirmar, resaltado' : "quedan {$capitulo['pendientes']} puntos por confirmar, resaltados" }} en amarillo.
                            </p>
                        @endif

                        {!! $capitulo['html'] !!}
                    </div>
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
    </div>
@endsection
