@foreach($messages as $type)
    <x-message compact icon type="{{$type['type']->statusType()}}">
        <x-slot:header>
            {{$type['type']->statusMessage()}}
        </x-slot:header>
        <ul>
            @foreach($type['checks'] as $item)
                <li wire:key="{{$item['check']->type()->value}}-{{$loop->iteration}}">
                    @if ($item['check']->isMultiLine())
                        <x-accordion id="{{$item['check']->type()->value}}-{{$item['check']->value}}">
                            <x-slot name="header">
                                <div>{{$item['check']->multiLineHeader()}}</div>
                            </x-slot>
                            <div class="px-4">
                                @foreach($item['lines'] as $line)
                                    <div wire:key="{{$item['check']->type()->value}}-{{$item['check']->value}}-{{$loop->iteration}}">
                                        {{ $line }}
                                    </div>
                                @endforeach
                                @if($item['moreLines'] > 0)
                                    <div class="italic">…and {{ number_format($item['moreLines']) }} more</div>
                                @endif
                            </div>
                        </x-accordion>
                    @else
                        {{$item['message']}}
                    @endif
                </li>
            @endforeach
        </ul>
    </x-message>
@endforeach
