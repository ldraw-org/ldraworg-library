@props(['hasButtonBar' => true, 'mainModelName' => '', 'modelType' => 'part', 'modelId' => null, 'parts' => []])
<div class="flex flex-col space-y-2">
    @if ($hasButtonBar)
        @if($modelType === 'part')
            <x-3d-viewer.button-bar.part-review />
        @else
            <x-3d-viewer.button-bar.model />
        @endif
    @endif
    <div class="relative flex flex-col w-full h-full">
        <div id="3d-viewer-container" {{ $attributes }}>
            <canvas id="3d-viewer-canvas" class="size-full"></canvas>
        </div>
        <x-3d-viewer.message />
        @if ($hasButtonBar)
            <x-3d-viewer.button.reset class="absolute top-3 right-3" action="resetCamera" aria-label="Reset camera" title="Reset camera: turn and zoom back to the start. Keeps the view and options.">
                <x-library-icon :icon="\App\Enums\LibraryIcon::ViewerHome" class="w-5" color="fill-gray-700" />
            </x-3d-viewer.button.reset>
        @endif
        @if ($hasButtonBar && $modelType === 'part')
            <x-3d-viewer.bfc-legend />
        @endif
    </div>
</div>
@push('scripts')
    <script id="3d-viewer-defaults" type="application/json">{!! Js::encode(compact('modelType', 'modelId', 'mainModelName', 'parts')) !!}</script>
    @vite('resources/js/3d-viewer.js')
@endpush
