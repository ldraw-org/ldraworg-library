<x-layout.documentation>
    <x-slot:title>{{$document->title . ($document->draft ? ' (Draft)' : '')}}</x-slot>
    <div class="p-4 space-y-6">
        <div>
            <h1 class="py-2 font-bold text-4xl">{{$document->title . ($document->draft ? ' (Draft)' : '')}}</h1>
        </div>
        @if ($toc != '')
            <details class="md:hidden border border-gray-200 rounded-lg p-2">
                <summary class="font-bold cursor-pointer">Table of Contents</summary>
                <nav class="pt-2">{!! $toc !!}</nav>
            </details>
        @endif
        <div class="flex flex-row gap-x-4">
            <nav class="hidden lg:block w-52 shrink-0 self-start sticky top-4 max-h-[calc(100dvh-2rem)] overflow-y-auto">
                <x-document.toc compact :categories="collect($document->category()->get())" />
            </nav>
            <x-document.body :class="\Illuminate\Support\Arr::toCssClasses(['min-w-0 flex-1 border-gray-200 lg:border-l lg:pl-4', 'md:border-r md:pr-4' => $toc != ''])" :$document :content="$doc_content" />
            @if ($toc != '')
                <nav class="hidden md:block w-44 lg:w-52 shrink-0 self-start sticky top-4 max-h-[calc(100dvh-2rem)] overflow-y-auto pr-1">{!! $toc !!}</nav>
            @endif
        </div>
     </div>
</x-layout.documentation>
