@use("\App\Enums\LibraryIcon")
<div x-data="{ open: true, showDismissed: false }" {{ $attributes->class('flex flex-col') }}>
    @if($issues->isNotEmpty())
        <button
            type="button"
            @click="open = !open"
            aria-expanded="true"
            :aria-expanded="open"
            @class([
                'flex flex-row items-center gap-4 w-full px-4 py-3 text-left border-b rounded-t-lg cursor-pointer',
                'bg-red-100 border-red-200' => $hasBlockingIssues,
                'bg-yellow-100 border-yellow-200' => !$hasBlockingIssues,
            ])
        >
            <x-library-icon
                :icon="$hasBlockingIssues ? LibraryIcon::Error : LibraryIcon::Alert"
                class="w-12 shrink-0"
                :color="$hasBlockingIssues ? 'fill-red-700' : 'fill-yellow-800'"
            />
            <span class="grow">
                <span class="block text-lg font-bold">
                    <span @class(['text-red-800' => $hasBlockingIssues, 'text-yellow-800' => !$hasBlockingIssues])>{{ $count }}</span>
                    {{ $heading }}
                </span>
                @if($hasBlockingIssues)
                    <span class="block text-red-800">{{ $breakdown }}</span>
                @endif
            </span>
            <x-library-icon
                :icon="LibraryIcon::TableSortDesc"
                class="w-7 shrink-0 transition-transform rotate-180"
                color="fill-blue-600"
                ::class="{ 'rotate-180': open }"
            />
        </button>
        <ul x-show="open" class="flex flex-col gap-1.5 px-1 sm:px-3 py-2 border-b border-gray-200">
            @foreach($issues as $issue)
                <li
                    wire:key="status-issue-{{ $issue['key'] }}"
                    x-data="{ showDetails: false }"
                    @class([
                        'border rounded-md px-3 py-2',
                        'bg-red-50 border-red-200' => !$issue['isWarning'],
                        'bg-yellow-50 border-yellow-200' => $issue['isWarning'],
                    ])
                >
                    <div class="flex flex-row items-center gap-3">
                        <x-library-icon
                            :icon="$issue['icon']"
                            class="w-9 shrink-0"
                            :color="$issue['isWarning'] ? 'fill-yellow-700' : 'fill-red-700'"
                        />
                        <div class="flex flex-col sm:flex-row grow min-w-0">
                            <div @class([
                                'font-bold sm:w-44 shrink-0',
                                'text-red-700' => !$issue['isWarning'],
                                'text-yellow-800' => $issue['isWarning'],
                            ])>
                                {{ $issue['label'] }}
                            </div>
                            <div class="min-w-0 wrap-break-word">{{ $issue['text'] }}</div>
                        </div>
                        @if($issue['url'] !== null)
                            <a href="{{ $issue['url'] }}" class="flex flex-row items-center gap-1 shrink-0 text-blue-600 hover:underline">
                                {{ $issue['linkText'] }}
                                <x-library-icon :icon="LibraryIcon::PageNext" class="w-6" color="fill-blue-600" />
                            </a>
                        @elseif($issue['linkText'] !== null)
                            <button
                                type="button"
                                @click="showDetails = !showDetails"
                                aria-expanded="false"
                                :aria-expanded="showDetails"
                                class="flex flex-row items-center gap-1 shrink-0 text-blue-600 hover:underline cursor-pointer"
                            >
                                {{ $issue['linkText'] }}
                                <x-library-icon
                                    :icon="LibraryIcon::PageNext"
                                    class="w-6 transition-transform"
                                    color="fill-blue-600"
                                    ::class="{ 'rotate-90': showDetails }"
                                />
                            </button>
                        @endif
                        @if($issue['isDismissable'] && $canDismissWarnings)
                            <button
                                type="button"
                                wire:click="dismissWarning('{{ $issue['key'] }}')"
                                class="shrink-0 text-blue-600 hover:underline cursor-pointer"
                            >
                                Dismiss
                            </button>
                        @endif
                    </div>
                    @if($issue['linkText'] !== null && $issue['url'] === null)
                        <div x-show="showDetails" x-cloak class="mt-2 ps-12 wrap-break-word">
                            @foreach($issue['parts'] as $subpart)
                                <div wire:key="uncertified-subfile-{{ $subpart->id }}">
                                    <a
                                        href="{{ route('parts.show', $subpart) }}"
                                        class="underline decoration-dotted hover:decoration-solid hover:text-gray-500"
                                    >{{ $subpart->filename }} ({{ $subpart->part_status->label() }})</a>
                                </div>
                            @endforeach
                            @foreach($issue['lines'] as $line)
                                <div>{{ $line }}</div>
                            @endforeach
                            @if($issue['moreLines'] > 0)
                                <div class="italic">…and {{ number_format($issue['moreLines']) }} more</div>
                            @endif
                        </div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
    @if($dismissedWarnings->isNotEmpty())
        <button
            type="button"
            @click="showDismissed = !showDismissed"
            aria-expanded="false"
            :aria-expanded="showDismissed"
            class="flex flex-row items-center gap-1 w-fit px-4 py-2 text-blue-600 hover:underline cursor-pointer"
        >
            {{ $dismissedWarnings->count() }} dismissed {{ Str::plural('warning', $dismissedWarnings->count()) }}
            <x-library-icon
                :icon="LibraryIcon::PageNext"
                class="w-6 transition-transform"
                color="fill-blue-600"
                ::class="{ 'rotate-90': showDismissed }"
            />
        </button>
        <ul x-show="showDismissed" x-cloak class="flex flex-col gap-1.5 px-1 sm:px-3 pb-2 border-b border-gray-200">
            @foreach($dismissedWarnings as $warning)
                <li
                    wire:key="dismissed-warning-{{ $warning['key'] }}"
                    class="flex flex-row items-center gap-3 border border-gray-200 bg-gray-50 rounded-md px-3 py-2"
                >
                    <div class="grow min-w-0 wrap-break-word">{{ $warning['text'] }}</div>
                    @if($canDismissWarnings)
                        <button
                            type="button"
                            wire:click="restoreWarning('{{ $warning['key'] }}')"
                            class="shrink-0 text-blue-600 hover:underline cursor-pointer"
                        >
                            Restore
                        </button>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
