{{-- What the viewer is doing, or what went wrong --}}
<p x-data x-bind:hidden="! $store.viewer3d.message" x-cloak x-text="$store.viewer3d.message" role="status"
    class="pointer-events-none absolute left-3 right-24 sm:left-24 top-3 mx-auto w-fit rounded-lg px-3 py-1.5 text-sm wrap-anywhere"
    x-bind:class="{
        'bg-gray-100': $store.viewer3d.messageType === 'info',
        'bg-amber-100 text-amber-900': $store.viewer3d.messageType === 'warning',
        'bg-red-100 text-red-900': $store.viewer3d.messageType === 'error',
    }"></p>
