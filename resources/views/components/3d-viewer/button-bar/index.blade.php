@props(['views', 'options'])

<div x-data class="flex flex-row flex-wrap items-center gap-x-6 gap-y-2 text-sm">
    <fieldset class="flex w-full rounded-lg border border-gray-300 bg-gray-100 p-0.5 sm:w-auto">
        <legend class="sr-only">View</legend>
        {{ $views }}
    </fieldset>
    <fieldset class="flex flex-wrap gap-x-4">
        <legend class="sr-only">Show</legend>
        {{ $options }}
    </fieldset>
    <div class="flex flex-wrap gap-2 sm:ml-auto">
        <x-3d-viewer.button.reset label="Reset display" action="resetDisplay" title="Back to Normal with all options off. Keeps the camera where it is." />
        <x-3d-viewer.button.reset label="Reset camera" action="resetCamera" title="Turn and zoom back to the start. Keeps the view and options." />
    </div>
</div>
