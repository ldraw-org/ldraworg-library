<div>
    <x-slot:title>LDraw.org Official Model Repository - Make a File OMR Compliant</x-slot>
    <div class="flex flex-col space-y-2">
        <div class="text-2xl font-bold">
            Make a File OMR Compliant
        </div>
        <p>
            Upload an LDraw model to download it as an MPD that follows the
            @if($specUrl = $this->specificationUrl())
                <a class="underline decoration-dotted hover:decoration-solid" href="{{ $specUrl }}">OMR specification</a>.
            @else
                OMR specification.
            @endif
            The MPD and its files are named after the set, each model file gets the standard header with the
            model's author and license, moved parts are replaced by the parts they moved to, and unofficial
            parts from the Parts Tracker are included under the set's name. Keywords and history are kept, and
            parts the file already includes are left as they are. You are asked for the set, author or license only when the file does not give them.
            Nothing is saved.
        </p>
        <form wire:submit="make" class="flex flex-col space-y-2">
            {{ $this->form }}

            @if($fileChecked && array_filter($fromFile = $this->fromFile()) !== [])
                <div>
                    <div class="font-bold">From the file</div>
                    <ul class="list-disc list-inside">
                        @foreach(array_filter($fromFile) as $label => $value)
                            <li wire:key="from-file-{{ $label }}">{{ Str::ucfirst($label) }}: {{ $value }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <x-filament::button type="submit" class="w-fit">
                <x-filament::loading-indicator wire:loading wire:target="make" class="h-5 w-5" />
                Make compliant and download
            </x-filament::button>
        </form>
        @if(!is_null($madeFilename))
            <div wire:key="made-{{ $madeFilename }}" class="flex flex-col space-y-2">
                <div class="font-bold">{{ $madeFilename }}</div>
                @if($warnings !== [])
                    <x-message compact icon type="warning">
                        <x-slot:header>
                            Check the following before submitting the model
                        </x-slot:header>
                        <ul>
                            @foreach($warnings as $warning)
                                <li wire:key="made-warning-{{ $loop->iteration }}">{{ $warning }}</li>
                            @endforeach
                        </ul>
                    </x-message>
                @endif
                @if($embedded !== [])
                    <div>
                        <div class="font-bold">Included from the Parts Tracker</div>
                        <ul class="list-disc list-inside">
                            @foreach($embedded as $name)
                                <li wire:key="made-embedded-{{ $loop->iteration }}">{{ $name }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($removed !== [])
                    <div>
                        <div class="font-bold">Embedded parts replaced by official parts</div>
                        <ul class="list-disc list-inside">
                            @foreach($removed as $old => $new)
                                <li wire:key="made-removed-{{ $loop->iteration }}">{{ $old }} &rarr; {{ $new }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($updated !== [])
                    <div>
                        <div class="font-bold">Embedded parts updated from the Parts Tracker</div>
                        <ul class="list-disc list-inside">
                            @foreach($updated as $name)
                                <li wire:key="made-updated-{{ $loop->iteration }}">{{ $name }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($moved !== [])
                    <div>
                        <div class="font-bold">Moved parts replaced</div>
                        <ul class="list-disc list-inside">
                            @foreach($moved as $old => $new)
                                <li wire:key="made-moved-{{ $loop->iteration }}">{{ $old }} &rarr; {{ $new }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if($renamed !== [])
                    <div>
                        <div class="font-bold">Renamed files</div>
                        <ul class="list-disc list-inside">
                            @foreach($renamed as $old => $new)
                                <li wire:key="made-renamed-{{ $loop->iteration }}">{{ $old }} &rarr; {{ $new }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
        @endif
    </div>
    <x-filament-actions::modals />
</div>
