<?php

use App\Enums\PartCategory;
use App\Models\LdrawColour;
use App\Services\Markdown\MarkdownService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

it('renders the table of contents apart from the body', function () {
    $markdown = "# Intro\n\nText\n\n## Details\n\nMore text";

    $document = app(MarkdownService::class)->parse($markdown, true);

    expect((string) $document->toc)
        ->toContain('<ul class="my-0 text-sm space-y-3">')
        ->toContain('<a class="underline decoration-dotted hover:decoration-solid" href="#content-intro">Intro</a>')
        ->toContain('href="#content-details">Details</a>');
    expect((string) $document->content)
        ->toContain('id="content-details"')
        ->toContain('<p>More text</p>')
        ->not->toContain('my-0 text-sm space-y-3');
});

it('builds the table of contents when the document ends inside an open block', function (string $ending) {
    $markdown = "# Intro\n\n" . $ending;

    $document = app(MarkdownService::class)->parse($markdown, true);

    expect((string) $document->toc)->toContain('href="#content-intro"');
    expect((string) $document->content)->not->toContain('[TOC]');
})->with([
    'unclosed code fence' => "```\ncode never closed",
    'trailing html block' => "<div>\n<p>Legacy HTML</p>\n</div>",
]);

it('keeps an author written [TOC] line as body text', function () {
    $markdown = "# Intro\n\n[TOC]\n\n## Details\n\nAfter";

    $document = app(MarkdownService::class)->parse($markdown, true);

    expect((string) $document->content)
        ->toContain('<p>[TOC]</p>')
        ->toContain('id="content-details"')
        ->toContain('<p>After</p>');
    expect((string) $document->toc)->not->toContain('After');
});

it('returns no table of contents when none is requested or there are no headings', function (string $markdown, bool $withToc) {
    $document = app(MarkdownService::class)->parse($markdown, $withToc);

    expect((string) $document->toc)->toBe('');
})->with([
    'not requested' => ["# Intro\n\nText", false],
    'no headings' => ['Just text', true],
]);

it('points anchor links at the matching heading', function () {
    $markdown = "## Part Names\n\n[names](#part-names) [elsewhere](#missing)";

    $html = (string) app(MarkdownService::class)->parse($markdown)->content;

    expect($html)
        ->toContain('href="#content-part-names">names</a>')
        ->toContain('href="#missing">elsewhere</a>');
});

it('opens only external links in a new tab', function () {
    config(['app.url' => 'https://library.ldraw.org']);
    $markdown = '[relative](/parts) [anchor](#x) [library](https://library.ldraw.org/parts) [external](https://example.com/page)';

    $html = (string) app(MarkdownService::class)->parse($markdown)->content;

    expect(substr_count($html, 'target="_blank"'))->toBe(1);
    expect($html)->toMatch('#<a [^>]*target="_blank"[^>]*href="https://example\.com/page"#');
});

it('styles tables like the site tables and keeps column alignment', function () {
    $markdown = "| Name | Count |\n|------|------:|\n| Brick | 2 |";

    $html = (string) app(MarkdownService::class)->parse($markdown)->content;

    expect($html)
        ->toContain('<table class="border border-gray-200 rounded-lg w-full">')
        ->toContain('<thead class="border-b-2 border-b-black">')
        ->toContain('<tbody class="divide-y">')
        ->toContain('<th class="p-2 bg-gray-200 font-bold text-left">Name</th>')
        ->toContain('<th class="p-2 bg-gray-200 font-bold" align="right">Count</th>')
        ->toContain('<td class="p-2" align="right">2</td>');
});

it('styles indented code and images', function () {
    $markdown = "    0 FILE main.ldr\n\n![Part](/images/part.png)";

    $html = (string) app(MarkdownService::class)->parse($markdown)->content;

    expect($html)
        ->toContain('<pre><code class="whitespace-pre-wrap wrap-break-word font-mono">0 FILE main.ldr')
        ->toContain('class="max-w-full object-scale-down rounded"');
});

it('converts old cms html to markdown', function () {
    $html = <<<'HTML'
        <div class="content"><h2>Header</h2>
        <p>The line is <strong>required</strong> in <span style="color:red">every</span> file.<script>alert(1)</script></p>
        <pre>0 Name: 3001.dat</pre>
        <ul><li><a href="https://www.ldraw.org/">LDraw</a></li></ul>
        <table><tr><th>Meta</th></tr><tr><td>!LDRAW_ORG</td></tr></table></div>
        HTML;

    $markdown = app(MarkdownService::class)->convertHtml($html);

    expect($markdown)->toBe(<<<'MARKDOWN'
        ## Header

        The line is **required** in every file.

        ```
        0 Name: 3001.dat
        ```

        - [LDraw](https://www.ldraw.org/)

        | Meta |
        |---|
        | !LDRAW\_ORG |
        MARKDOWN);
});

it('keeps tables with merged cells as html when converting', function () {
    $html = "<p>Before</p><table>\n<tr><th colspan=\"2\">Both</th></tr>\n\n<tr><td><b>a</b></td><td>b</td></tr></table><p>After</p>";

    $markdown = app(MarkdownService::class)->convertHtml($html);

    expect($markdown)->toBe("Before\n\n<table>\n<tbody><tr><th colspan=\"2\">Both</th></tr>\n<tr><td><b>a</b></td><td>b</td></tr></tbody></table>\n\nAfter");
});

it('points old cms images at the png file name they are stored under when converting', function () {
    $html = '<p><img src="https://www.ldraw.org/uploads/images/Articles/Sticker%20orientation.PNG" alt="Orientation">'
        . '<img src="/uploads/quad.jpg" alt="Quad">'
        . '<img src="https://example.com/photo.png" alt="Elsewhere"></p>';

    $markdown = app(MarkdownService::class)->convertHtml($html);

    expect($markdown)->toBe('![Orientation](Sticker-orientation.png)![Quad](quad.png)![Elsewhere](https://example.com/photo.png)');
});

it('points images written as a file name at the uploaded image', function () {
    $markdown = '![Quad](quad.png) ![Missing](bowtie.png) ![Missing again](bowtie.png) ![Remote](https://example.com/a.png) ![Local](/images/a.png)';

    $document = app(MarkdownService::class)->parse($markdown, false, ['quad.png' => 'https://library.test/media/1/quad.png']);

    expect((string) $document->content)
        ->toContain('src="https://library.test/media/1/quad.png"')
        ->toContain('src="bowtie.png"')
        ->toContain('src="https://example.com/a.png"')
        ->toContain('src="/images/a.png"');
    expect($document->missingImages)->toBe(['bowtie.png']);
});

it('detects html block and wrapper tags', function (string $content, bool $expected) {
    expect(app(MarkdownService::class)->containsHtml($content))->toBe($expected);
})->with([
    'paragraph' => ['<p>Text</p>', true],
    'wrapper div' => ['<div class="x">Text</div>', true],
    'markdown' => ["# Title\n\nSome *text*", false],
    'markdown with inline html' => ['H<sub>2</sub>O and a<br>break', false],
]);

it('replaces a categories tag with every part category in categories.txt order', function (string $tag) {
    $html = (string) app(MarkdownService::class)->parse("Allowed:\n\n{$tag}\n\nAfter")->content;

    $items = array_map(fn (PartCategory $category): string => '<li>' . e($category->value) . '</li>', PartCategory::cases());
    expect($html)
        ->toContain('<ul class="pl-6 list-disc columns-2 md:columns-4">' . implode('', $items) . '</ul>')
        ->toContain('<p>After</p>')
        ->not->toContain('{{');
})->with([
    'spaced' => '{{ categories }}',
    'unspaced' => '{{categories}}',
]);

it('leaves unknown tags and tags in text or code as written', function (string $markdown, string $expected) {
    $html = (string) app(MarkdownService::class)->parse($markdown)->content;

    expect($html)
        ->toContain($expected)
        ->not->toContain('<li>Animal</li>');
})->with([
    'unknown tag' => ['{{ unknown }}', '<p>{{ unknown }}</p>'],
    'inside a sentence' => ['See {{ categories }} here', '<p>See {{ categories }} here</p>'],
    'fenced code' => ["```\n{{ categories }}\n```", '{{ categories }}'],
    'indented code' => ['    {{ categories }}', '{{ categories }}'],
]);

it('replaces a colours tag with the colour definitions ordered by code', function () {
    LdrawColour::factory()->create([
        'code' => 114, 'name' => 'Glitter_Trans_Dark_Pink', 'value' => '#DF6695', 'edge' => '#B9275F', 'alpha' => 128,
        'glitter' => true, 'material_value' => '#B92790', 'material_fraction' => 0.17, 'material_vfraction' => 0.2, 'material_size' => 1,
    ]);
    LdrawColour::factory()->create(['code' => 0, 'name' => 'Black', 'value' => '#1B2A34', 'edge' => '#808080']);
    LdrawColour::factory()->create(['code' => 21, 'name' => 'Glow_In_Dark_Opaque', 'value' => '#E0FFB0', 'edge' => '#B8FF4D', 'alpha' => 245, 'luminance' => 15]);
    LdrawColour::factory()->create(['code' => 383, 'name' => 'Chrome_Silver', 'value' => '#E0E0E0', 'edge' => '#A4A4A4', 'chrome' => true]);

    $html = (string) app(MarkdownService::class)->parse("{{ colours }}")->content;

    expect($html)
        ->toContain('<div class="overflow-x-auto"><table class="border border-gray-200 rounded-lg w-full"><thead class="border-b-2 border-b-black"><tr>')
        ->toContain('<th class="p-2 bg-gray-200 font-bold text-left whitespace-nowrap">0 !COLOUR</th>')
        ->toContain('<th class="p-2 bg-gray-200 font-bold text-left">v</th>')
        ->toContain('<td class="p-2">Black</td><td class="p-2 whitespace-nowrap">CODE 0</td><td class="p-2">VALUE</td>'
            . '<td class="p-2 text-gray-50" style="background: #1B2A34;">#1B2A34</td><td class="p-2">EDGE</td>'
            . '<td class="p-2 text-gray-950" style="background: #808080;">#808080</td>'
            . '<td class="p-2 whitespace-nowrap"></td><td class="p-2 whitespace-nowrap"></td><td class="p-2"></td>')
        ->toContain('<td class="p-2 whitespace-nowrap">ALPHA 245</td><td class="p-2 whitespace-nowrap">LUMINANCE 15</td>')
        ->toContain('<td class="p-2">CHROME</td>')
        ->toContain('<td class="p-2">MATERIAL GLITTER VALUE #B92790 FRACTION 0.17 VFRACTION 0.2 SIZE 1</td>')
        ->toMatch('/CODE 0<.*CODE 21<.*CODE 114<.*CODE 383</s');
});

it('shows each colour rendered on a brick ahead of its definition', function () {
    Storage::fake(config('media-library.disk_name'));
    $red = LdrawColour::factory()->create(['code' => 4, 'name' => 'Red', 'value' => '#B40000', 'edge' => '#333333']);
    $red->addMedia(UploadedFile::fake()->image('4.png'))->toMediaCollection('image');
    LdrawColour::factory()->create(['code' => 0, 'name' => 'Black', 'value' => '#1B2A34', 'edge' => '#808080']);

    $html = (string) app(MarkdownService::class)->parse("{{ colours }}")->content;

    expect($html)
        ->toContain('<tr><th class="p-2 bg-gray-200 font-bold text-left whitespace-nowrap"></th><th class="p-2 bg-gray-200 font-bold text-left whitespace-nowrap">0 !COLOUR</th>')
        ->toContain('<tr><td class="p-2"></td><td class="p-2 whitespace-nowrap">0 !COLOUR</td><td class="p-2">Black</td>')
        ->toContain('<tr><td class="p-2"><img src="' . str_replace('=', '&#61;', $red->fresh()->getFirstMediaUrl('image')) . '" alt="Red" class="w-12 max-w-none" /></td><td class="p-2 whitespace-nowrap">0 !COLOUR</td><td class="p-2">Red</td>');
});

it('renders a colours tag with no colours as an empty table', function () {
    $html = (string) app(MarkdownService::class)->parse("{{ colours }}")->content;

    expect($html)
        ->toContain('<th class="p-2 bg-gray-200 font-bold text-left whitespace-nowrap">[MATERIAL]</th>')
        ->toContain('<tbody class="divide-y"></tbody>');
});

it('strips scripts and event handlers from the rendered html', function () {
    $markdown = "# Intro\n\n<script>alert(1)</script><img src=x onerror=alert(1)>";

    $document = app(MarkdownService::class)->parse($markdown, true);

    expect((string) $document->content)
        ->not->toContain('<script')
        ->not->toContain('onerror');
});
