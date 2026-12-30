@props(['view', 'label'])

{{-- Click also comes with the arrow keys, but not with space on the chosen view --}}
<label {{ $attributes->class('relative flex-1 cursor-pointer') }}>
    <input type="radio" name="3d-viewer-view" value="{{ $view }}" class="peer absolute inset-0 m-0 cursor-pointer opacity-0"
        x-bind:checked="$store.viewer3d.view === '{{ $view }}'"
        x-on:click="$store.viewer3d.show('{{ $view }}')"
        x-on:keydown.space.prevent="$store.viewer3d.show('{{ $view }}')">
    <span class="block rounded-md px-3 py-1 text-center font-semibold text-gray-600 hover:text-gray-950 peer-checked:bg-gray-800 peer-checked:text-white peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-blue-600">{{ $label }}</span>
</label>
