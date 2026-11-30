<x-slot:title>
    Part File Checker
</x-slot>
<div class="flex flex-col space-y-2">
    <div class="text-2xl font-bold">
        Part File Checker
    </div>
    <p>
        Upload an LDraw file to run the same error checks used by the Parts Tracker submit form.
        The file is not saved or submitted.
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
        </div>
    @endif
</div>
