@props(['document', 'content'])
<div {{ $attributes }}>
    @unless ($document->maintainer?->isUnmaintained() ?? true)
    <x-message compact type="{{$document->draft ? 'warning' : 'info'}}">
        <x-slot:header>
            Maintained By: {{$document->maintainer->name}}<br>
        </x-slot:>
        @if ($document->revision_history != '' && $document->draft == false)
            <div>
                    <strong>Revision History:</strong>
                    <div class="flex flex-col space-y-2">
                        {!! app(\App\Services\Markdown\MarkdownService::class)->parse($document->revision_history)->content !!}
                    </div>
            </div>
        @endif
        @if ($document->draft == false)
            <p>
                This is an ratified, official LDraw.org document.
                Non-adminstrative changes can only be made with the approval of the maintainer.
            </p>
        @else
            <p>
                This document is in a draft status and it not currently ratified for use.
            </p>
        @endif
    </x-message>
    @endunless
    <div class="flex flex-col space-y-2">
        {!! $content !!}
    </div>
</div>
