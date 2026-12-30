{{-- The colours of the BFC view in ldraw-viewer --}}
<div x-data x-bind:hidden="$store.viewer3d.view !== 'bfc'" x-cloak
    class="pointer-events-none absolute bottom-3 right-3 rounded-lg border border-gray-200 bg-white/90 px-3 py-1.5 text-sm">
    <div class="flex flex-col gap-x-4 sm:flex-row">
        <div class="flex items-center gap-1.5"><span class="size-3.5 rounded-sm bg-[#237841]"></span>Front</div>
        <div class="flex items-center gap-1.5"><span class="size-3.5 rounded-sm bg-[#C91A09]"></span>Back</div>
        <div class="flex items-center gap-1.5"><span class="size-3.5 rounded-sm bg-[#0055BF]"></span>Not certified</div>
    </div>
</div>
