<button type="button" title="Turn and zoom back to the start. Keeps the view and options."
    {{ $attributes->class('cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-semibold hover:bg-gray-100') }}
    x-on:click="$store.viewer3d.resetCamera()">
    Reset view
</button>
