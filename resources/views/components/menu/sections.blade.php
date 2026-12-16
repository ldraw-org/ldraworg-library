<nav aria-label="Sections" {{ $attributes }}>
    <ul class="flex flex-wrap items-center gap-1 whitespace-nowrap">
        @foreach($sections as $section)
            <li>
                <a href="{{ $section['link'] }}"
                   @if($section['current']) aria-current="true" @endif
                   @class([
                       'block px-3 py-1.5 rounded-lg border text-sm font-medium no-underline transition-colors',
                       'bg-white border-gray-300 text-gray-900' => $section['current'],
                       'border-transparent text-gray-700 hover:bg-white/60' => !$section['current'],
                   ])>
                    {{ $section['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
