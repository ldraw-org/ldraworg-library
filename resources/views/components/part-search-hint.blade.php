@use('App\Enums\LibraryIcon')
@use('Illuminate\Support\HtmlString')
@php
    $hint = new HtmlString(
        '<ul class="list-disc pl-4">'
        . '<li>Parts must match all of the words</li>'
        . '<li><b>"quotes"</b> match a phrase</li>'
        . '<li><b>-word</b> excludes a word and <b>-"quotes"</b> a phrase; include at least one other word</li>'
        . '<li>Words need at least 2 characters</li>'
        . '<li>Dimensions: <b>2x2</b> or <b>2 x 2 x 1.667</b></li>'
        . '<li>Decimals: <b>1.2</b></li>'
        . '<li>Hyphens become <b>d</b> and only match file names: <b>4-4edge</b>. For other text, leave out the hyphen part: <b>375</b> for 375-2</li>'
        . '</ul>'
    );
@endphp
<x-filament::icon-button
    :icon="LibraryIcon::Info->value"
    color="gray"
    label="Search help"
    :tooltip="$hint"
/>
