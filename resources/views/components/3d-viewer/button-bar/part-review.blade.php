<x-3d-viewer.button-bar>
    <x-slot:views>
        <x-3d-viewer.button.view view="normal" label="Normal" title="The part in its own colours, with edge lines" />
        <x-3d-viewer.button.view view="harlequin" label="Harlequin" title="Harlequin: a random colour for each surface. Press again for new colours." />
        <x-3d-viewer.button.view view="bfc" label="BFC" title="Back face culling: shows which side of each surface is the front" />
        <x-3d-viewer.button.view view="photo" label="Photo" title="Realistic light, shadows and materials" />
    </x-slot>
    <x-slot:color>
        <x-3d-viewer.color-picker />
    </x-slot>
    <x-slot:options>
        <x-3d-viewer.button.option option="studLogos" label="Stud logos" title="Show the logo on the studs" />
        <x-3d-viewer.button.option option="origin" label="Origin" title="Show the origin and the axes: +X red, −Y green (up), +Z blue" />
        <x-3d-viewer.button.option option="texmapFallback" label="Texture fallback" title="Show what programs without texture support show" x-bind:hidden="! $store.viewer3d.hasTexture" x-cloak />
    </x-slot>
</x-3d-viewer.button-bar>
