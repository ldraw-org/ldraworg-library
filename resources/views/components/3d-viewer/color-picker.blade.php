{{-- The colour for everything in the part that has the main colour, 16. Escape closes only the list, not the window around it --}}
<div x-data="viewer3dColorPicker" x-on:keydown.escape="open && $event.stopPropagation()">
    <button type="button" x-ref="button" popovertarget="3d-viewer-colors" aria-haspopup="dialog"
        class="flex min-h-8 cursor-pointer items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-2 py-1 hover:bg-gray-100 disabled:cursor-default disabled:bg-white disabled:opacity-50"
        x-bind:disabled="! $store.viewer3d.color || ['harlequin', 'bfc'].includes($store.viewer3d.view)"
        x-bind:title="['harlequin', 'bfc'].includes($store.viewer3d.view) ? 'Has no effect in this view' : 'The colour for everything in the part that has the main colour, 16'">
        <span>Main colour</span>
        <x-3d-viewer.color-swatch color="$store.viewer3d.color?.css" />
        <span class="max-w-44 truncate font-semibold" x-text="$store.viewer3d.color?.code === 16 ? '16' : $store.viewer3d.color && `${$store.viewer3d.color.code} ${$store.viewer3d.color.name}`"></span>
        <svg viewBox="0 0 16 16" class="size-4 fill-none stroke-gray-500 stroke-2" aria-hidden="true"><path d="M4 6l4 4 4-4" /></svg>
    </button>
    <div id="3d-viewer-colors" popover x-ref="list" aria-label="Main colour" x-on:toggle="toggled($event.newState === 'open')"
        class="fixed inset-auto m-0 w-108 max-w-[calc(100vw-1rem)] flex-col rounded-lg border border-gray-300 bg-white text-sm text-gray-950 shadow-xl open:flex">
        <input type="search" x-ref="search" x-model="search" x-on:keydown.enter.prevent="search.trim() && pick(groups[0]?.colors[0])"
            placeholder="Search name or code" aria-label="Search colours by name or code" autocomplete="off"
            class="m-2 rounded-md border border-gray-300 bg-white px-2.5 py-1.5">
        <div class="min-h-0 overflow-y-auto px-2 pb-2">
            <template x-for="group in open ? groups : []" x-bind:key="group.title">
                <div class="grid grid-cols-2 gap-0.5">
                    <h3 class="col-span-2 mx-1 mt-2 text-xs font-semibold text-gray-600" x-show="group.title" x-text="group.title"></h3>
                    <template x-for="color in group.colors" x-bind:key="color.code">
                        <button type="button" x-on:click="pick(color)" x-bind:title="`${color.code} ${color.name}`"
                            x-bind:aria-current="color.code === $store.viewer3d.color?.code ? 'true' : null"
                            class="flex min-h-7.5 min-w-0 cursor-pointer items-center gap-1.5 rounded-sm p-1 text-left hover:bg-blue-100 aria-[current]:bg-blue-100">
                            <x-3d-viewer.color-swatch color="color.css" />
                            <span class="truncate" x-text="`${color.code} ${color.name}`"></span>
                        </button>
                    </template>
                </div>
            </template>
            <p class="p-1" x-show="open && groups.length === 0">No colour has that name or code.</p>
        </div>
    </div>
</div>
