<nav aria-label="Section menu" x-data="{ menuOpen: false }" class="relative">
    <button type="button"
            class="md:hidden"
            @click="menuOpen = !menuOpen"
            aria-expanded="false"
            :aria-expanded="menuOpen.toString()"
            aria-controls="primary-menu"
            aria-label="Menu">
        <x-library-icon :icon="\App\Enums\LibraryIcon::Menu" class="w-8 h-8" />
    </button>
    <div id="primary-menu"
         :class="{ hidden: !menuOpen, flex: menuOpen }"
         class="hidden md:flex flex-row bg-white rounded-lg border border-gray-300 w-fit">
        <ul class="flex flex-col divide-y md:flex-row items-stretch md:divide-x divide-gray-200">
            @foreach($items as $item)
                <x-menu.item :$item />
            @endforeach
        </ul>
    </div>
</nav>
