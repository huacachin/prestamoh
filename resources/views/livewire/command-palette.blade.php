<div x-data="commandPalette()" x-cloak>

    {{-- Backdrop + Modal --}}
    <div x-show="open"
         x-transition.opacity.duration.150ms
         @click.self="close()"
         @keydown.escape.window="close()"
         class="cmdk-backdrop">

        <div class="cmdk-modal" @click.stop x-trap.inert.noscroll="open">

            {{-- Search bar --}}
            <div class="cmdk-search">
                <i class="ti ti-search cmdk-search__icon"></i>
                <input type="text"
                       name="query"
                       x-ref="searchInput"
                       wire:model.live.debounce.250ms="query"
                       @keydown.arrow-down.prevent="moveDown()"
                       @keydown.arrow-up.prevent="moveUp()"
                       @keydown.enter.prevent="activate()"
                       placeholder="Buscar clientes, créditos, navegar… (cmd+k)"
                       autocomplete="off">
                <kbd class="cmdk-kbd">esc</kbd>
            </div>

            {{-- Loading mini --}}
            <div wire:loading wire:target="query" class="cmdk-loading">
                <i class="ti ti-loader-2 spin"></i> Buscando…
            </div>

            <div class="cmdk-results" wire:loading.remove wire:target="query">

                @php
                    $items = [];
                    foreach ($clients as $c)  $items[] = ['kind'=>'client',  'data'=>$c];
                    foreach ($credits as $c)  $items[] = ['kind'=>'credit',  'data'=>$c];
                    foreach ($nav as $n)      $items[] = ['kind'=>'nav',     'data'=>$n];
                    foreach ($actions as $a)  $items[] = ['kind'=>'action',  'data'=>$a];
                @endphp

                <span x-init="setItemsCount({{ count($items) }})"
                      x-data="{ n: {{ count($items) }} }"
                      x-effect="setItemsCount(n)"
                      style="display:none;"></span>

                @if(count($items) === 0)
                    <div class="cmdk-empty">
                        <i class="ti ti-search-off"></i>
                        @if($query !== '')
                            <p>Sin resultados para <strong>"{{ $query }}"</strong></p>
                        @else
                            <p>Comenzá a tipear para buscar…</p>
                        @endif
                    </div>
                @endif

                @php $idx = -1; @endphp

                @if(count($clients))
                    <div class="cmdk-group">CLIENTES</div>
                    @foreach($clients as $c)
                        @php $idx++; @endphp
                        <a href="{{ $c['url'] }}" class="cmdk-item"
                           :class="selectedIndex === {{ $idx }} ? 'cmdk-item--active' : ''"
                           @mouseenter="selectedIndex = {{ $idx }}">
                            <i class="ti {{ $c['icon'] }} cmdk-item__icon"></i>
                            <div class="cmdk-item__main">
                                <div class="cmdk-item__title">{{ $c['title'] }}</div>
                                <div class="cmdk-item__sub">{{ $c['sub'] }}</div>
                            </div>
                        </a>
                    @endforeach
                @endif

                @if(count($credits))
                    <div class="cmdk-group">CRÉDITOS</div>
                    @foreach($credits as $c)
                        @php $idx++; @endphp
                        <a href="{{ $c['url'] }}" class="cmdk-item"
                           :class="selectedIndex === {{ $idx }} ? 'cmdk-item--active' : ''"
                           @mouseenter="selectedIndex = {{ $idx }}">
                            <i class="ti {{ $c['icon'] }} cmdk-item__icon"></i>
                            <div class="cmdk-item__main">
                                <div class="cmdk-item__title">{{ $c['title'] }}</div>
                                <div class="cmdk-item__sub">{{ $c['sub'] }}</div>
                            </div>
                        </a>
                    @endforeach
                @endif

                @if(count($nav))
                    <div class="cmdk-group">IR A…</div>
                    @foreach($nav as $n)
                        @php $idx++; @endphp
                        <a href="{{ $n['url'] }}" class="cmdk-item"
                           :class="selectedIndex === {{ $idx }} ? 'cmdk-item--active' : ''"
                           @mouseenter="selectedIndex = {{ $idx }}">
                            <i class="ti {{ $n['icon'] }} cmdk-item__icon"></i>
                            <div class="cmdk-item__main">
                                <div class="cmdk-item__title">{{ $n['title'] }}</div>
                            </div>
                            @if($n['sub'])
                                <kbd class="cmdk-kbd cmdk-kbd--small">{{ $n['sub'] }}</kbd>
                            @endif
                        </a>
                    @endforeach
                @endif

                @if(count($actions))
                    <div class="cmdk-group">ACCIONES</div>
                    @foreach($actions as $a)
                        @php $idx++; @endphp
                        <a href="{{ $a['url'] }}" class="cmdk-item"
                           :class="selectedIndex === {{ $idx }} ? 'cmdk-item--active' : ''"
                           @mouseenter="selectedIndex = {{ $idx }}">
                            <i class="ti {{ $a['icon'] }} cmdk-item__icon"></i>
                            <div class="cmdk-item__main">
                                <div class="cmdk-item__title">{{ $a['title'] }}</div>
                            </div>
                            @if($a['sub'])
                                <kbd class="cmdk-kbd cmdk-kbd--small">{{ $a['sub'] }}</kbd>
                            @endif
                        </a>
                    @endforeach
                @endif
            </div>

            {{-- Footer --}}
            <div class="cmdk-footer">
                <span>
                    <kbd class="cmdk-kbd"><i class="ti ti-arrow-up"></i></kbd>
                    <kbd class="cmdk-kbd"><i class="ti ti-arrow-down"></i></kbd>
                    navegar
                </span>
                <span>
                    <kbd class="cmdk-kbd"><i class="ti ti-corner-down-left"></i></kbd>
                    abrir
                </span>
                <span>
                    <kbd class="cmdk-kbd">esc</kbd>
                    cerrar
                </span>
                <span class="ms-auto">
                    <kbd class="cmdk-kbd">?</kbd>
                    atajos
                </span>
            </div>
        </div>
    </div>

    {{-- Modal de Atajos (?) --}}
    <div x-show="helpOpen"
         x-transition.opacity.duration.150ms
         @click.self="helpOpen = false"
         @keydown.escape.window="helpOpen = false"
         class="cmdk-backdrop">
        <div class="cmdk-modal cmdk-modal--help" @click.stop>
            <div class="cmdk-search" style="border-bottom:1px solid #e8eaf0;">
                <i class="ti ti-keyboard cmdk-search__icon"></i>
                <strong class="letra-14">Atajos de teclado</strong>
                <button type="button" @click="helpOpen=false" class="cmdk-kbd cursor-mano">esc</button>
            </div>
            <div class="cmdk-help-grid">
                <div class="cmdk-help-section">
                    <h6>Paleta</h6>
                    <div class="cmdk-help-row"><kbd>cmd</kbd> <kbd>k</kbd> <span>Abrir paleta de comandos</span></div>
                    <div class="cmdk-help-row"><kbd>?</kbd> <span>Mostrar atajos</span></div>
                </div>
                <div class="cmdk-help-section">
                    <h6>Navegar</h6>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>d</kbd> <span>Dashboard</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>c</kbd> <span>Clientes</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>r</kbd> <span>Préstamos</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>p</kbd> <span>Pagos</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>i</kbd> <span>Ingresos</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>e</kbd> <span>Egresos</span></div>
                    <div class="cmdk-help-row"><kbd>g</kbd> <kbd>a</kbd> <span>Apertura caja</span></div>
                </div>
                <div class="cmdk-help-section">
                    <h6>Crear</h6>
                    <div class="cmdk-help-row"><kbd>n</kbd> <kbd>c</kbd> <span>Nuevo cliente</span></div>
                    <div class="cmdk-help-row"><kbd>n</kbd> <kbd>r</kbd> <span>Nuevo préstamo</span></div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function commandPalette() {
    return {
        open: false,
        helpOpen: false,
        selectedIndex: 0,
        itemsCount: 0,
        comboBuffer: '',
        comboTimer: null,

        init() {
            // Listener global de teclado
            window.addEventListener('keydown', (e) => this.handleGlobalKey(e));

            // Foco al abrir
            this.$watch('open', (v) => {
                if (v) {
                    this.selectedIndex = 0;
                    this.$nextTick(() => this.$refs.searchInput?.focus());
                }
            });

            // Reset selección cuando llegan nuevos items
            window.addEventListener('cmdk-items-changed', () => {
                this.selectedIndex = 0;
            });
        },

        setItemsCount(n) {
            this.itemsCount = n;
            this.selectedIndex = Math.min(this.selectedIndex, Math.max(0, n - 1));
        },

        handleGlobalKey(e) {
            // Si se está tipeando en un input/textarea, ignorar excepto ESC y Cmd+K
            const tag = (e.target?.tagName || '').toLowerCase();
            const inField = ['input','textarea','select'].includes(tag) || e.target?.isContentEditable;

            // Cmd+K / Ctrl+K → abrir paleta
            if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 'k') {
                e.preventDefault();
                this.toggle();
                return;
            }

            if (this.open || this.helpOpen) return;
            if (inField) return;

            // ? → mostrar ayuda
            if (e.key === '?') {
                e.preventDefault();
                this.helpOpen = true;
                return;
            }

            // Combos g+letra y n+letra (estilo Gmail)
            const k = e.key.toLowerCase();
            if (this.comboBuffer === '') {
                if (k === 'g' || k === 'n') {
                    this.comboBuffer = k;
                    clearTimeout(this.comboTimer);
                    this.comboTimer = setTimeout(() => this.comboBuffer = '', 1200);
                    e.preventDefault();
                }
            } else {
                const combo = this.comboBuffer + k;
                this.comboBuffer = '';
                clearTimeout(this.comboTimer);
                const url = this.comboToUrl(combo);
                if (url) { window.location.href = url; e.preventDefault(); }
            }
        },

        comboToUrl(combo) {
            const map = {
                'gd': @json(auth()->user()?->can('dashboard') ? route('dashboard.index') : null),
                'gc': @json(auth()->user()?->can('clientes') ? route('clients.index') : null),
                'gr': @json(auth()->user()?->can('creditos') ? route('credits.index') : null),
                'gp': @json(auth()->user()?->can('pagos') ? route('payments.index') : null),
                'gi': @json(auth()->user()?->can('caja.ingresos') ? route('cash.incomes') : null),
                'ge': @json(auth()->user()?->can('caja.egresos') ? route('cash.expenses') : null),
                'ga': @json(auth()->user()?->can('caja.apertura') ? route('cash.opening') : null),
                'nc': @json(auth()->user()?->can('clientes') ? route('clients.create') : null),
                'nr': @json(auth()->user()?->can('creditos') ? route('credits.create') : null),
            };
            return map[combo] || null;
        },

        toggle() { this.open ? this.close() : this.openPalette(); },
        openPalette() { this.open = true; this.selectedIndex = 0; },
        close() { this.open = false; this.$wire.set('query', ''); },

        moveDown() { if (this.itemsCount > 0) this.selectedIndex = (this.selectedIndex + 1) % this.itemsCount; this.scrollIntoView(); },
        moveUp()   { if (this.itemsCount > 0) this.selectedIndex = (this.selectedIndex - 1 + this.itemsCount) % this.itemsCount; this.scrollIntoView(); },

        scrollIntoView() {
            this.$nextTick(() => {
                const el = document.querySelector('.cmdk-item--active');
                el?.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            });
        },

        activate() {
            const el = document.querySelectorAll('.cmdk-item')[this.selectedIndex];
            if (el?.href) window.location.href = el.href;
        },
    };
}
</script>

{{-- Los estilos de esta vista están en public/assets/scss/app/vistas/_comunes.scss --}}
