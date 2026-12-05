@props(['document', 'content'])
<div {{ $attributes }}>
    <x-message compact type="{{$document->draft ? 'warning' : 'info'}}">
        <x-slot:header>
            Maintained By: {{$document->maintainer}}<br>
        </x-slot:>
        @if ($document->revision_history != '' && $document->draft == false)
            <div>
                    <strong>Revision History:</strong>
                    <div class="flex flex-col space-y-2">
                        @if ($document->type == \App\Enums\DocumentType::Markdown)
                            {!! str($document->revision_history)->markdown()->sanitizeHtml() !!}
                        @else
                            {!! str($document->revision_history)->sanitizeHtml() !!}
                        @endif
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
    <div class="flex flex-col space-y-2">
        @if ($document->type == \App\Enums\DocumentType::Markdown)
            {!! $content !!}
        @else
            {!! str($content)->sanitizeHtml() !!}
        @endif
    </div>
</div>
