<x-mail::message>
# Parts Tracker Weekly Hold Summary for {{$date->format('Y-m-d')}}

You have {{$parts->count()}} {{Str::plural('part', $parts->count())}} on the Parts Tracker with a status of **Hold (Errors Found)**.

@foreach($parts as $part)
<x-mail::panel>
@if($part->hasMedia('image'))
![{{$part->description}}]({{$message->embed($part->getFirstMediaPath('image', 'feed-image'))}})
@endif
## [{{$part->filename}} - {{$part->description}}]({{route('parts.show', $part)}})

**On hold for:** {{$holdReason($part)}}

See [{{route('parts.show', $part)}}]({{route('parts.show', $part)}})

</x-mail::panel>
@endforeach
</x-mail::message>
