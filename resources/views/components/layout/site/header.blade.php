@props(['logo', 'menu'])
<header class="w-full py-4 px-2 space-y-4">
    <div class="flex flex-wrap items-center gap-x-6 gap-y-3">

        {{-- Logo --}}
        <div class="flex-none order-1">
            <a href="{{ route('index') }}" class="block">
                <img
                    src="{{ asset('/images/banners/' . $logo . '.png') }}"
                    class="w-auto h-auto max-h-12 md:max-h-14"
                    alt="{{ config('app.name') }} logo"
                >
            </a>
        </div>

        {{-- Sections --}}
        <x-menu.sections :type="$menu" class="order-3 basis-full lg:order-2 lg:basis-auto" />

        {{-- Right icons --}}
        <div class="flex items-center space-x-3 shrink-0 order-2 lg:order-3 ml-auto">
            @livewire('search.menu-item')
            @auth
                <x-menu.user-icon />
            @else
                <div class="border rounded-lg px-2 py-1 bg-white">
                    <a href="{{ request()->routeIs('login') ? route('login') : route('login', ['redirect' => request()->fullUrl()]) }}">Login</a>
                </div>
            @endauth
        </div>

    </div>

    {{-- Section menu --}}
    <x-menu :type="$menu" />
</header>
