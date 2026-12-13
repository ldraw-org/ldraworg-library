@props(['event'])
@use("\App\Enums\LibraryIcon")
<div {{ $attributes->merge(['class' => 'flex-flex-col space-y-4']) }}>
    <div class="flex flex-row space-x-4 place-items-center" >
        <x-event.icon :$event />
        <div class="flex flex-row space-x-2 place-items-center font-bold">
            <div>
                @if($forumMessageUrl !== null)
                    <a class="text-blue-500 visited:text-violet-500 hover:text-blue-300 hover:underline" href="{{ $forumMessageUrl }}" title="Send a private message on the LDraw.org forum">{{ $authorString }}</a>
                @else
                    {{ $authorString }}
                @endif
            </div>
            @if($authorIcon !== null)
                <div class="flex flex-row">
                    <x-library-icon :icon="$authorIcon" class="w-5" title="{{$authorIconTitle}}"/>
                </div>
            @endif
            <div>
                {{ $eventText }}
            </div>
        </div>
        <div title="{{ $eventDateTime }}" class="text-xs text-gray-500">
            {{ $formattedDate }}
        </div>
    </div>
    @if($comment !== null || $hasHeaderEditAccordion)
        <div class="mt-4 event-comment font-mono center max-w-screen-xl w-full break-words overflow-auto">
            @if($hasHeaderEditAccordion)
                <x-event.list.edit-accordian :changes="$event->header_changes" />
                @if($comment !== null)
                    Comment:<br>
                @endif
            @endif
            @if($comment !== null)
                {{ $comment }}
            @endif
        </div>
    @endif
</div>
