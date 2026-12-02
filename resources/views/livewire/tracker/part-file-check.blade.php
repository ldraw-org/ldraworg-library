<x-slot:title>
    Part File Checker
</x-slot>
<div class="flex flex-col space-y-2">
    <div class="text-2xl font-bold">
        Part File Checker
    </div>
    <p>
        Upload an LDraw file to run the same error checks used by the Parts Tracker submit form.
    </p>
    {{ $this->form }}
    @if(!is_null($messages))
        <div wire:key="check-results-{{ $checkedFilename }}" class="flex flex-col space-y-2">
            <div class="font-bold">{{ $checkedFilename }}</div>
            @if($messages->isEmpty())
                <x-message compact icon type="info">
                    <x-slot:header>
                        No errors or warnings found
                    </x-slot:header>
                </x-message>
            @else
                <x-message.submit-validation :filename="$checkedFilename" :state="['messages' => $messages]" />
            @endif
            @if($fixableCount > 0)
                <p>
                    {{ number_format($fixableCount) }} {{ Str::plural('error', $fixableCount) }} can be fixed automatically.
                    Quads may be reordered or split into triangles and identical lines are removed, so check the fixed file before submitting it.
                </p>
            @endif
            @if($this->canProcess())
                <x-filament::button wire:click="processFile" class="w-fit">
                    <x-filament::loading-indicator wire:loading wire:target="processFile" class="h-5 w-5" />
                    @if($fixableCount > 0 && $this->shouldOptimize())
                        Fix errors, optimize and download
                    @elseif($fixableCount > 0)
                        Fix errors and download
                    @else
                        Optimize and download
                    @endif
                </x-filament::button>
            @endif
        </div>
    @endif
    @if(!is_null($fixedMessages))
        <div wire:key="fixed-results-{{ $checkedFilename }}" class="flex flex-col space-y-2">
            <div class="font-bold">{{ $checkedFilename }} after {{ $processedSteps }}</div>
            @if($fixedMessages->isEmpty())
                <x-message compact icon type="info">
                    <x-slot:header>
                        No errors or warnings remain
                    </x-slot:header>
                </x-message>
            @else
                <x-message.submit-validation :filename="$checkedFilename" :state="['messages' => $fixedMessages]" />
            @endif
        </div>
    @endif
</div>
