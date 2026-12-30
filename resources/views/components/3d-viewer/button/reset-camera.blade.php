<button type="button" x-data aria-label="Reset camera" title="Reset camera: turn and zoom back to the start. Keeps the view and options."
    {{ $attributes->class('cursor-pointer rounded-lg border border-gray-300 bg-white px-3 py-1.5 hover:bg-gray-100') }}
    x-on:click="$store.viewer3d.resetCamera()">
    <x-library-icon :icon="\App\Enums\LibraryIcon::ViewerHome" class="w-5" color="fill-gray-700" />
</button>
