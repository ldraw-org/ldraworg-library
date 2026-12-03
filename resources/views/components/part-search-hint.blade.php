@use('App\Enums\LibraryIcon')
@use('Illuminate\Support\HtmlString')
@php
    $hint = new HtmlString(
        '<ul class="list-disc pl-4">'
        . '<li>Parts must match all of the words</li>'
        . '<li><b>"quotes"</b> match a phrase</li>'
        . '<li><b>-word</b> excludes a word; include at least one other word</li>'
        . '<li>Words need at least 2 characters</li>'
        . '<li>Dimensions: <b>2x2</b> without spaces, or <b>"2 x 2"</b> in quotes</li>'
        . '<li>Decimals: <b>1.2</b> or <b>1p2</b></li>'
        . '</ul>'
    );
@endphp
<x-filament::icon-button
    :icon="LibraryIcon::Info->value"
    color="gray"
    label="Search help"
    :tooltip="$hint"
/>
