@props(['label', 'action'])

<button type="button" x-data {{ $attributes->class('cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold hover:bg-gray-100') }}
    x-on:click="$store.viewer3d.{{ $action }}()">
    {{ $label }}
</button>
