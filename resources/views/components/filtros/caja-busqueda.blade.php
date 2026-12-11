{{-- La caja de texto de una búsqueda, con su lupa y una ✕ para limpiarla. La caja va en el slot, con
     su wire:model y lo que necesite la pantalla; la ✕ aparece sola cuando hay algo escrito (para eso
     la caja necesita un placeholder) y avisa a Livewire con un evento «input». --}}
<div {{ $attributes->class('filtros-buscar') }}>
    <i class="ti ti-search" aria-hidden="true"></i>
    {{ $slot }}
    <button type="button" class="filtros-limpiar" title="Limpiar el texto" aria-label="Limpiar el texto"
            onclick="const caja = this.parentElement.querySelector('input'); caja.value = ''; caja.dispatchEvent(new Event('input', { bubbles: true })); caja.focus();">
        <i class="ti ti-x" aria-hidden="true"></i>
    </button>
</div>
