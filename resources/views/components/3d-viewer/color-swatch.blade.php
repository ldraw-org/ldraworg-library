@props(['color'])

{{-- Clear colours show the squares behind them --}}
<span class="size-4.5 shrink-0 rounded-sm border border-black/20" x-bind:style="{ '--color': {{ $color }} }"
    style="background: linear-gradient(var(--color), var(--color)), repeating-conic-gradient(#bbb 0 25%, #fff 0 50%) 0 0 / 8px 8px"></span>
