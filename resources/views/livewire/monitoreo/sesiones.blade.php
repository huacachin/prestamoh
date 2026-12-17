{{-- 16/10 (Antony): "otro look and feel más moderno": indicadores arriba, barra de búsqueda,
     una tarjeta por usuario con avatar y estado, sesiones como filas con icono y los inicios de
     sesión como línea de tiempo. Se refresca solo cada 30 s (wire:poll). --}}
<div class="container-fluid monitoreo-sesiones" wire:poll.30s>
    {{-- Los estilos de esta vista están en public/assets/scss/app/vistas/_administracion.scss --}}

    <div class="row">
        <div class="col-sm-6">
            <h4 class="main-title title-modules texto-rojo">MONITOREO</h4>
        </div>
        <div class="col-sm-6 mt-sm-2">
            <ul class="breadcrumb breadcrumb-start float-sm-end">
                <li class="d-flex">
                    <i class="ti ti-devices f-s-16"></i>
                    <a href="#" class="f-s-14 d-flex gap-2"><span class="d-none d-md-block">Seguridad</span></a>
                </li>
                <li class="breadcrumb-item active"><span>Sesiones de los usuarios</span></li>
            </ul>
        </div>
    </div>

    @if(! $disponibles)
        <div class="alert alert-warning py-2 small">
            <i class="ti ti-alert-triangle"></i> Este servidor guarda las sesiones en archivos: el monitoreo necesita que se guarden
            en la base de datos (<code>SESSION_DRIVER=database</code>).
        </div>
    @endif

    {{-- Indicadores --}}
    <div class="mon-kpis">
        <div class="mon-kpi">
            <div class="mon-kpi-ico" style="background:#dcfce7;color:#166534;"><i class="ti ti-users"></i></div>
            <div><div class="mon-kpi-num">{{ $usuariosConSesion }}</div><div class="mon-kpi-label">usuario(s) con sesión abierta</div></div>
        </div>
        <div class="mon-kpi">
            <div class="mon-kpi-ico" style="background:#e0e7ff;color:#3730a3;"><i class="ti ti-devices"></i></div>
            <div><div class="mon-kpi-num">{{ $totalSesiones }}</div><div class="mon-kpi-label">sesión(es) en total</div></div>
        </div>
        <div class="mon-kpi">
            <div class="mon-kpi-ico" style="background:#d1fae5;color:#065f46;"><i class="ti ti-activity"></i></div>
            <div><div class="mon-kpi-num">{{ $activasAhora }}</div><div class="mon-kpi-label">con actividad en {{ \App\Support\SesionesActivas::MINUTOS_ACTIVA }} min</div></div>
        </div>
        <div class="mon-kpi">
            <div class="mon-kpi-ico" style="background:#fee2e2;color:#991b1b;"><i class="ti ti-shield-x"></i></div>
            <div><div class="mon-kpi-num">{{ $fallidosSemana }}</div><div class="mon-kpi-label">intento(s) fallido(s) en 7 días</div></div>
        </div>
    </div>

    {{-- Barra --}}
    {{-- Filtros. 11/12 (diseño robusto): la barra es la pieza común <x-filtros>. Aquí solo se dice qué
         lleva; cuánto mide cada cosa, cómo se acomoda y cómo se ve lo decide la pieza (antes: .mon-toolbar,
         .mon-buscar y .mon-fechas del <style> de esta vista, con flex: 1 1 220px; max-width: 360px en
         la lista y width: 112px en cada fecha). --}}
    <x-filtros>
        {{-- 16/10 (Antony): desplegable de usuarios activos en vez de buscador de texto. --}}
        <x-filtros.campo etiqueta="Usuario" tipo="largo" para="monitoreo-usuario">
            <select id="monitoreo-usuario" class="form-select form-select-sm" wire:model.live="usuarioId" title="Usuario">
                <option value="">Todos los usuarios activos</option>
                @foreach($usuariosActivos as $ua)
                    <option value="{{ $ua->id }}">{{ $ua->username }} · {{ $ua->name }}</option>
                @endforeach
            </select>
        </x-filtros.campo>

        <x-filtros.campo tipo="casilla">
            <div class="form-check form-switch">
                <input class="form-check-input" type="checkbox" id="soloConSesion" wire:model.live="soloConSesion">
                <label class="form-check-label" for="soloConSesion">Solo con sesión abierta</label>
            </div>
        </x-filtros.campo>

        {{-- 16/10 (Antony): rango de fechas de los inicios de sesión con el datepicker del sistema (clase .dates). --}}
        <x-filtros.rango etiqueta="Inicios" para="monitoreo-desde">
            <x-slot:desde>
                <input type="text" id="monitoreo-desde" name="desde" autocomplete="off" aria-label="Desde" class="form-control form-control-sm dates" placeholder="Desde" wire:model.live="desde" title="Desde (aaaa-mm-dd)">
            </x-slot:desde>
            <x-slot:hasta>
                <input type="text" id="monitoreo-hasta" name="hasta" autocomplete="off" aria-label="Hasta" class="form-control form-control-sm dates" placeholder="Hasta" wire:model.live="hasta" title="Hasta (aaaa-mm-dd)">
            </x-slot:hasta>
        </x-filtros.rango>

        @if($desde !== '' || $hasta !== '')
            <x-filtros.acciones>
                <x-boton color="light" icono="x" solo-icono wire:click="limpiarFechas">Quitar el rango</x-boton>
            </x-filtros.acciones>
        @endif

        <x-filtros.acciones lado="derecha">
            <x-filtros.nota><i class="ti ti-refresh" aria-hidden="true"></i> Se actualiza solo cada 30 s · <span class="mon-vivo"></span> actividad reciente</x-filtros.nota>
        </x-filtros.acciones>
    </x-filtros>

    @forelse($bloques as $b)
        @php
            $u = $b['usuario'];
            $n = $b['sesiones']->count();
            $ajenas = $b['sesiones']->where('actual', false)->count();
            $enLinea = $b['sesiones']->contains(fn ($s) => $s['activa']);
            $estado = $enLinea ? 'en-linea' : ($n ? 'conectado' : 'sin-sesion');
            $iniciales = mb_strtoupper(mb_substr((string) $u->username, 0, 2));
            $ultima = $b['sesiones']->first()['ultima'] ?? null;
        @endphp
        <div class="mon-usuario" wire:key="usuario-{{ $u->id }}">
            <div class="mon-cab">
                <div class="mon-avatar {{ $estado === 'sin-sesion' ? '' : $estado }}">
                    {{ $iniciales }}
                    <span class="mon-punto {{ $enLinea ? 'activa' : '' }}"></span>
                </div>
                <div class="flex-grow-1 ancho-min-0">
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="mon-nombre">{{ $u->username }}</span>
                        @if($b['rol'])<span class="mon-chip">{{ ucfirst($b['rol']) }}</span>@endif
                        @if($u->status !== 'active')<span class="mon-chip ambar"><i class="ti ti-user-off"></i> Cesado</span>@endif
                        @if($b['fallidos'] > 0)
                            <span class="mon-chip rojo" title="Intentos de inicio de sesión fallidos en los últimos 7 días"><i class="ti ti-alert-triangle"></i> {{ $b['fallidos'] }} fallido(s)</span>
                        @endif
                    </div>
                    <div class="mon-sub d-flex flex-wrap align-items-center gap-2">
                        <span>{{ $u->name }}</span>
                        @if($ultima)
                            {{-- 16/10 (Antony): la última actividad resalta a simple vista: verde si es de hace minutos,
                                 ámbar si es de la última hora, gris si es más vieja. --}}
                            @php $minutos = $ultima->diffInMinutes(now()); @endphp
                            <span class="mon-chip mon-ultima {{ $minutos <= \App\Support\SesionesActivas::MINUTOS_ACTIVA ? 'verde' : ($minutos <= 60 ? 'ambar' : 'gris') }}" title="{{ $ultima->format('d/m/Y H:i:s') }}">
                                <i class="ti ti-clock-hour-4"></i> última actividad <b>{{ $ultima->diffForHumans() }}</b>
                            </span>
                        @endif
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    @if($estado === 'en-linea')
                        <span class="mon-chip verde"><span class="mon-vivo"></span> En línea</span>
                    @elseif($estado === 'conectado')
                        <span class="mon-chip ambar"><i class="ti ti-clock"></i> Conectado, sin actividad</span>
                    @else
                        <span class="mon-chip gris"><i class="ti ti-plug-off"></i> Sin sesión</span>
                    @endif
                    <span class="mon-chip">{{ $n }} sesión(es) abierta(s)</span>
                    @if($ajenas > 0)
                        <button type="button" class="btn btn-sm btn-outline-danger mon-cerrar" wire:click="cerrarTodas({{ $u->id }})"
                                data-confirmar="¿Cerrar {{ $ajenas === 1 ? 'la sesión' : "las {$ajenas} sesiones" }} de <b>{{ e($u->username) }}</b>?<br><small>Tendrá que volver a iniciar sesión.</small>"
                                data-confirmar-ok="Sí, cerrar" data-confirmar-titulo="Cerrar sesiones">
                            <i class="ti ti-logout"></i> <span>Cerrar {{ $ajenas === 1 ? 'su sesión' : 'todas sus sesiones' }}</span>
                        </button>
                    @endif
                </div>
            </div>
            <div class="mon-cuerpo">
                {{-- Sesiones abiertas --}}
                <div class="mon-col">
                    <div class="mon-titulo"><i class="ti ti-devices"></i> Sesiones abiertas</div>
                    @if($n === 0)
                        <div class="mon-vacio">Sin sesiones abiertas.</div>
                    @else
                        <div class="mon-sesiones">
                        @foreach($b['sesiones'] as $s)
                            <div class="mon-sesion {{ $s['actual'] ? 'actual' : '' }}" wire:key="sesion-{{ md5($s['id']) }}">
                                <div class="mon-dev"><i class="ti {{ $s['agente']['dispositivo'] === 'Celular' ? 'ti-device-mobile' : ($s['agente']['dispositivo'] === 'Tablet' ? 'ti-device-tablet' : 'ti-device-desktop') }}"></i></div>
                                <div class="mon-sesion-txt">
                                    <div class="mon-sesion-l1">
                                        <span class="{{ $s['activa'] ? 'mon-vivo' : 'mon-dormida' }}" title="{{ $s['activa'] ? 'Con actividad ahora' : 'Sin actividad reciente' }}"></span>
                                        {{ $s['agente']['dispositivo'] }} · {{ $s['agente']['plataforma'] }}
                                        <span class="text-muted fw-normal">· {{ $s['agente']['navegador'] }}</span>
                                        @if($s['actual'])<span class="mon-chip verde">Esta sesión</span>@endif
                                    </div>
                                    <div class="mon-sesion-l2">
                                        <span class="mon-ip" style="{{ \App\Support\ColorDeIp::estilo($paleta[$s['ip']] ?? null) }}"><i class="ti ti-world"></i> {{ $s['ip'] ?: '—' }}</span>
                                        <span title="{{ $s['ultima']->format('d/m/Y H:i:s') }}"><i class="ti ti-clock"></i> {{ $s['ultima']->diffForHumans() }}</span>
                                    </div>
                                </div>
                                @unless($s['actual'])
                                    <button type="button" class="btn btn-sm btn-outline-danger mon-cerrar" wire:click="cerrarSesion('{{ $s['id'] }}')"
                                            data-confirmar="¿Cerrar esta sesión de <b>{{ e($u->username) }}</b>?<br><small>{{ e($s['agente']['texto']) }} · IP {{ e($s['ip'] ?? '—') }}</small>"
                                            data-confirmar-ok="Sí, cerrar" data-confirmar-titulo="Cerrar sesión" title="Cerrar esta sesión">
                                        <i class="ti ti-logout"></i> <span>Cerrar</span>
                                    </button>
                                @endunless
                            </div>
                        @endforeach
                        </div>
                    @endif
                </div>

                {{-- Inicios de sesión (auditoría): TODOS, en un recuadro con scroll, y cada IP distinta con su color.
                     16/10 (Antony): "hay que listar todos… y pintar las IPs de color distinto si son diferentes". --}}
                <div class="mon-col mon-inicios">
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                        <div class="mon-titulo mb-0"><i class="ti ti-login"></i> Inicios de sesión <span class="mon-chip">{{ $b['inicios']->count() }}</span></div>
                        @if($rango[0] || $rango[1])
                            <span class="mon-chip" title="Rango de fechas aplicado"><i class="ti ti-calendar"></i> {{ $rango[0] ? 'del '.$rango[0]->format('d/m/Y') : 'hasta' }} {{ $rango[1] ? ($rango[0] ? 'al ' : '').$rango[1]->format('d/m/Y') : 'en adelante' }}</span>
                        @endif
                        @if($b['ips']->isNotEmpty())
                            <span class="mon-sub">· {{ $b['ips']->count() }} IP(s) distinta(s):</span>
                            @foreach($b['ips'] as $ip => $veces)
                                <span class="mon-ip" style="{{ \App\Support\ColorDeIp::estilo($paleta[$ip] ?? null) }}" title="{{ $veces }} inicio(s) desde esta IP">{{ $ip }} <b>×{{ $veces }}</b></span>
                            @endforeach
                        @endif
                    </div>
                    @if($b['inicios']->isEmpty())
                        <div class="mon-vacio">{{ ($rango[0] || $rango[1]) ? 'Sin inicios de sesión en ese rango.' : 'Sin inicios de sesión registrados.' }}</div>
                    @else
                        <div class="mon-inicios-lista">
                            @foreach($b['inicios'] as $i)
                                <div class="mon-inicio">
                                    <span class="mon-fecha">{{ $i['fecha']->format('d/m/Y H:i') }}</span>
                                    <span class="mon-dato">{{ $i['agente'] }}</span>
                                    <span class="mon-ip" style="{{ \App\Support\ColorDeIp::estilo($i['ip'] ? ($paleta[$i['ip']] ?? null) : null) }}">{{ $i['ip'] ?: '—' }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="mon-usuario"><div class="mon-col mon-vacio">No hay usuarios que coincidan.</div></div>
    @endforelse
</div>
