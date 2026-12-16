@props(['item', 'depth' => 0])
@php
    $isTopLevel = $depth === 0;
    $opensRight = $isTopLevel ? 'md:left-0' : 'md:left-full';
    $opensLeft = $isTopLevel ? 'md:right-0' : 'md:right-full';
    $hasChildren = $item['children'] !== [];
    $entryClasses = [
        'flex items-center justify-between w-full text-left no-underline text-sm font-medium text-gray-700 whitespace-nowrap transition-colors cursor-pointer',
        'py-2 md:py-0 md:h-10 px-4' => $isTopLevel,
        'group-first/top:rounded-t-[7px] group-last/top:rounded-b-[7px] md:group-first/top:rounded-tr-none md:group-first/top:rounded-bl-[7px] md:group-last/top:rounded-tr-[7px] md:group-last/top:rounded-bl-none' => $isTopLevel,
        'py-2 px-4 hover:bg-gray-100' => !$isTopLevel,
        'bg-blue-50' => $item['active'],
    ];
@endphp
<li @class(['relative list-none', 'group/top' => $isTopLevel])
    @if($hasChildren)
        x-data="{
            open: false,
            opensLeft: false,
            toggle() {
                this.open = !this.open;
                if (this.open) {
                    this.opensLeft = false;
                    this.$nextTick(() => {
                        this.opensLeft = this.$refs.panel.getBoundingClientRect().right > document.documentElement.clientWidth;
                    });
                }
            },
        }"
        @click.outside="open = false"
        @keydown.escape="if (open) { open = false; $refs.toggle.focus(); $event.stopPropagation() }"
    @endif
>
    @if($hasChildren)
        <button type="button"
                x-ref="toggle"
                @click="toggle()"
                aria-haspopup="true"
                aria-expanded="false"
                :aria-expanded="open.toString()"
                @class($entryClasses)>
            <span class="flex-1">{{ $item['label'] }}</span>
            <x-library-icon :icon="\App\Enums\LibraryIcon::MenuDown"
                class="w-4 h-4 ml-2 transition-transform duration-200"
                ::class="{
                    'rotate-180': open && {{ $isTopLevel ? 'true' : 'false' }},
                    'md:-rotate-90': !open && {{ $isTopLevel ? 'false' : 'true' }},
                }" />
        </button>

        <div x-show="open"
             x-ref="panel"
             :class="opensLeft ? '{{ $opensLeft }}' : '{{ $opensRight }}'"
             x-cloak
             x-transition
             @class([
                'z-50 bg-white border border-gray-300 shadow-lg relative ml-4 md:ml-0',
                'md:absolute md:top-full' => $isTopLevel,
                'md:absolute md:top-0' => !$isTopLevel,
             ])>
            <ul class="flex flex-col min-w-[200px] py-1">
                @foreach($item['children'] as $child)
                    <x-menu.item :item="$child" :depth="$depth + 1" />
                @endforeach
            </ul>
        </div>
    @else
        <a href="{{ $item['link'] }}"
           @if($item['active']) aria-current="page" @endif
           @class($entryClasses)>
            {{ $item['label'] }}
        </a>
    @endif
</li>
