<x-slot:title>
    LDConfig Manager
</x-slot>
<div class="flex flex-col space-y-4">
    <div class="text-2xl font-bold">
        LDConfig Edit
    </div>
    <form wire:submit="review" @class(['flex flex-col space-y-4', 'hidden' => $reviewing])>
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">
                <x-filament::loading-indicator wire:loading wire:target="review" class="h-5 w-5" />
                Review Changes
            </x-filament::button>
        </div>
    </form>
    @if ($reviewing)
        <div class="flex flex-col space-y-4">
            <x-panel>
                <div class="text-lg font-bold">Changes to LDConfig.ldr</div>
                <ul class="list-disc pl-6">
                    @forelse ($this->changes as $change)
                        <li wire:key="change-{{ $loop->index }}">{{ $change }}</li>
                    @empty
                        <li>Only spacing or line endings changed.</li>
                    @endforelse
                </ul>
            </x-panel>
            @if ($this->warnings !== [])
                <x-message icon type="warning">
                    <x-slot:header>
                        Check these before saving
                    </x-slot:header>
                    <ul class="list-disc pl-6">
                        @foreach ($this->warnings as $warning)
                            <li wire:key="warning-{{ $loop->index }}">{{ $warning }}</li>
                        @endforeach
                    </ul>
                </x-message>
                <label class="flex items-center gap-2">
                    <input type="checkbox" wire:model="acknowledgeWarnings" class="rounded">
                    I have checked the warnings and want to save anyway
                </label>
                @error('acknowledgeWarnings')
                    <div class="text-sm text-red-600">{{ $message }}</div>
                @enderror
            @endif
            <div class="flex gap-2">
                <x-filament::button color="gray" wire:click="edit">
                    Back to Editing
                </x-filament::button>
                <x-filament::button wire:click="updateFiles">
                    <x-filament::loading-indicator wire:loading wire:target="updateFiles" class="h-5 w-5" />
                    Save
                </x-filament::button>
            </div>
        </div>
    @endif
</div>
