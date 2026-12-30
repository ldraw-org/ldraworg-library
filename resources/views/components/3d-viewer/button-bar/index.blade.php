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
    <x-3d-viewer.button.reset class="ml-auto" action="resetView" aria-label="Reset view" title="Reset view: back to Normal with all options off. Keeps the camera where it is.">
        <x-library-icon :icon="\App\Enums\LibraryIcon::Refresh" class="w-5" color="fill-gray-700" />
    </x-3d-viewer.button.reset>
</div>
