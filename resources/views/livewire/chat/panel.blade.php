{{-- Chat de consulta (23/10/2026, Antony): botón flotante abajo a la derecha, a la IZQUIERDA del
     botón de subir (.go-top ocupa right 24-74 px / bottom 48-98 px: no se tapa), y panel encima de ambos.
     El panel va por debajo de la cabecera fija (z 1001) para no tapar sus menús; el hilo se carga
     recién al abrir ($wire.abrirPanel). Dentro de x-data y x-on solo comillas simples. --}}
<div x-data="chatPanel()" x-on:chat-respondido.window="$nextTick(() => { bajar(); enfocar(); })" class="chat-consulta">

    <button type="button" class="chat-boton" :class="{ 'chat-boton--abierto': abierto }" x-on:click="alternar()"
            title="Chat de consulta: pregunta por un cliente o un crédito">
        <i class="ti" :class="abierto ? 'ti-x' : 'ti-message-chatbot'"></i>
    </button>

    <div class="card chat-panel" x-show="abierto" x-cloak x-transition.opacity.duration.120ms>
        <div class="chat-cabecera">
            <div class="chat-titulo">
                <b><i class="ti ti-message-chatbot"></i> Chat de consulta</b>
                <div class="chat-sub">
                    @if($abierto)
                        Solo lectura · gasto del mes USD {{ number_format($gastoMes, 2) }} · hoy {{ $preguntasHoy }} {{ $preguntasHoy === 1 ? 'pregunta' : 'preguntas' }}
                    @else
                        Solo lectura · cargando…
                    @endif
                </div>
            </div>
            <div class="chat-acciones">
                <button type="button" title="Conversaciones anteriores" x-on:click="historialAbierto = ! historialAbierto"><i class="ti ti-history"></i></button>
                <button type="button" title="Nueva conversación" wire:click="nueva" x-on:click="historialAbierto = false"
                        wire:loading.attr="disabled" wire:target="enviar,sugerir"><i class="ti ti-plus"></i></button>
                <button type="button" title="Cerrar" x-on:click="cerrar()"><i class="ti ti-x"></i></button>
            </div>
        </div>

        <div class="chat-historial" x-show="historialAbierto" x-cloak wire:loading.class="chat-bloqueado" wire:target="enviar,sugerir">
            @forelse($historial as $h)
                <a href="#" wire:click.prevent="abrir({{ $h->id }})" x-on:click="historialAbierto = false"
                   class="chat-historial-item {{ $h->id === $conversacionId ? 'activa' : '' }}">
                    <span class="chat-historial-titulo">{{ $h->titulo ?? 'Sin título' }}</span>
                    <span class="chat-historial-meta">{{ $h->ultima_actividad_at?->format('d/m H:i') }} · {{ $h->preguntas }} {{ $h->preguntas === 1 ? 'pregunta' : 'preguntas' }}</span>
                </a>
            @empty
                <div class="chat-historial-vacio">Todavía no hay conversaciones.</div>
            @endforelse
        </div>

        <div class="chat-cuerpo" x-ref="cuerpo">
            @if($abierto && $mensajes->isEmpty())
                <div class="chat-vacio">
                    <p>Pregunta en tus palabras por un cliente o un crédito. Solo consulto datos del sistema; no registro nada.</p>
                    <div class="chat-sugerencias">
                        @foreach(['¿Cómo va el cliente con expediente 48?', '¿Qué cuotas debe el crédito 28842?', '¿Cuál fue el último pago del crédito 29479?', '¿Qué documentos tiene el cliente Acuña Hilares?'] as $s)
                            <button type="button" wire:click="sugerir(@js($s))" x-on:click="setTimeout(() => bajar(), 30)"
                                    wire:loading.attr="disabled" wire:target="enviar,sugerir">{{ $s }}</button>
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach($mensajes as $m)
                @if($m->esAsistente())
                    <div class="chat-msg chat-msg--asistente {{ $m->error ? 'chat-msg--error' : '' }}" wire:key="m-{{ $m->id }}">
                        <div class="chat-md">{!! $m->contenidoHtml() !!}</div>
                        <div class="chat-meta">
                            @if($m->nombresDeHerramientas() !== [])
                                consultó {{ implode(', ', $m->nombresDeHerramientas()) }} ·
                            @endif
                            {{ number_format(($m->duracion_ms ?? 0) / 1000, 1) }} s · {{ number_format($m->tokens()) }} tokens · USD {{ number_format((float) $m->costo_usd, 4) }}
                        </div>
                    </div>
                @else
                    <div class="chat-msg chat-msg--usuario" wire:key="m-{{ $m->id }}">{{ $m->contenido }}</div>
                @endif
            @endforeach

            <div class="chat-msg chat-msg--asistente chat-pensando" wire:loading wire:target="enviar,sugerir,abrirPanel">
                <i class="ti ti-loader-2 chat-giro"></i> Consultando…
            </div>
        </div>

        <div class="chat-pie">
            <textarea wire:model="pregunta" rows="2" maxlength="1000" x-ref="entrada"
                      placeholder="Pregunta por un cliente o un crédito… (Enter envía, Shift+Enter baja de línea)"
                      x-on:keydown.enter="if (! $event.shiftKey) { $event.preventDefault(); $wire.enviar(); setTimeout(() => bajar(), 30); }"
                      wire:loading.attr="disabled" wire:target="enviar,sugerir"></textarea>
            <button type="button" class="chat-enviar" wire:click="enviar" x-on:click="setTimeout(() => bajar(), 30)"
                    wire:loading.attr="disabled" wire:target="enviar,sugerir" title="Enviar">
                <i class="ti ti-send"></i>
            </button>
        </div>
    </div>

    {{-- Los estilos de esta vista están en public/assets/scss/app/vistas/_comunes.scss --}}

    <script>
        function chatPanel() {
            return {
                abierto: false,
                historialAbierto: false,
                init() {
                    try { this.abierto = localStorage.getItem('chat-consulta-abierto') === '1'; } catch (e) {}
                    if (this.abierto) this.cargar();
                },
                alternar() { this.abierto ? this.cerrar() : this.abrir(); },
                abrir() {
                    this.abierto = true;
                    this.guardar();
                    this.cargar();
                    this.$nextTick(() => { this.bajar(); this.enfocar(); });
                },
                // El hilo se pide al servidor una sola vez por página, al abrir.
                cargar() { if (this.$wire && ! this.$wire.abierto) this.$wire.abrirPanel().then(() => this.$nextTick(() => this.bajar())); },
                cerrar() { this.abierto = false; this.historialAbierto = false; this.guardar(); },
                guardar() { try { localStorage.setItem('chat-consulta-abierto', this.abierto ? '1' : '0'); } catch (e) {} },
                bajar() { const c = this.$refs.cuerpo; if (c) c.scrollTop = c.scrollHeight; },
                enfocar() { if (this.abierto && this.$refs.entrada && ! this.$refs.entrada.disabled) this.$refs.entrada.focus(); },
            };
        }
    </script>
</div>
