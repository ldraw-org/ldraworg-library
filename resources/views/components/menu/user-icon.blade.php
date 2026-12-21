@php
    $itemClasses = 'block w-full px-4 py-2 text-left text-sm text-gray-700 hover:bg-purple-50 hover:text-purple-700 transition-colors';
@endphp
<div {{ $attributes }}>
    <div class="relative inline-block"
         x-data="{ open: false }"
         @click.outside="open = false"
         @keydown.escape="if (open) { open = false; $refs.toggle.focus(); $event.stopPropagation() }">

        <button type="button"
                x-ref="toggle"
                @click="open = !open"
                aria-label="Account menu"
                aria-haspopup="true"
                aria-expanded="false"
                :aria-expanded="open.toString()"
                class="w-8 h-8 rounded-full flex shrink-0 justify-center items-center bg-purple-300 cursor-pointer hover:bg-purple-400 transition-colors">
            <span class="text-black text-xs font-bold" aria-hidden="true">
                {{ str(Auth::user()->realname ?? 'User')->initials() }}
            </span>
        </button>

        <div class="absolute right-0 top-full mt-1 z-50 w-48 bg-white rounded-md shadow-lg border border-gray-200"
             x-show="open"
             x-cloak
             x-transition:enter="transition ease-out duration-150"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-100">
            <ul class="flex flex-col py-1">
                <li>
                    <a href="{{ route('dashboard.settings') }}" class="{{ $itemClasses }}">User Settings</a>
                </li>
                <li>
                    <a href="{{ route('dashboard.index') }}" class="{{ $itemClasses }}">User Dashboard</a>
                </li>
                @can(\App\Enums\Permission::AdminDashboardView)
                    <li class="border-t border-gray-100">
                        <a href="{{ route('admin.index') }}" class="{{ $itemClasses }}">Admin Dashboard</a>
                    </li>
                @endcan
                <li class="border-t border-gray-100">
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <input type="hidden" name="redirect" value="{{ request()->fullUrl() }}">
                        <button type="submit" class="{{ $itemClasses }}">Logout</button>
                    </form>
                </li>
            </ul>
        </div>
    </div>
</div>
