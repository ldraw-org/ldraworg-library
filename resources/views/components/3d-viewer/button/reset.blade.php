<button type="button" title="Back to Normal and the starting colour, with all options off. Keeps the camera where it is."
    {{ $attributes->class('cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 font-semibold hover:bg-gray-100') }}
    x-on:click="$store.viewer3d.reset()">
    Reset
</button>
