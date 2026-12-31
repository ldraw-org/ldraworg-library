@props(['option', 'label'])

<label {{ $attributes->class('flex min-h-8 cursor-pointer items-center gap-1.5') }}>
    <input type="checkbox" class="size-4 accent-gray-800"
        x-bind:checked="$store.viewer3d.{{ $option }}"
        x-on:change="$store.viewer3d.toggle('{{ $option }}')">
    <span>{{ $label }}</span>
</label>
