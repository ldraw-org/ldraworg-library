<x-layout.documentation>
    <x-slot:title>{{$document->title . ($document->draft ? ' (Draft)' : '')}}</x-slot>
    <div class="p-4 space-y-6">
        <div>
            <h1 class="py-2 font-bold text-4xl">{{$document->title . ($document->draft ? ' (Draft)' : '')}}</h1>
        </div>
        <div class="flex flex-row space-x-2">
            <div class="hidden md:contents h-screen sticky top-4">
              <x-document.toc :categories="collect($document->category()->get())" />
            </div>
            <x-document.body class="md:scroll-y-auto border-x px-1 border-gray-200 w-full" :$document :content="$doc_content" />
            @if ($toc != '')
                <div class="hidden md:flex flex-col h-screen sticky overflow-y-scroll top-4">{!! $toc !!}</div>
            @endif
        </div>
     </div>
</x-layout.documentation>
