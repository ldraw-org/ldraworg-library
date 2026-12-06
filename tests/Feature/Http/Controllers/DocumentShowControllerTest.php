<?php

use App\Models\Document\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('renders the revision history with the site markdown styles', function () {
    $document = Document::factory()->create([
        'published' => true,
        'revision_history' => "* 2024-01-01 First release\n* 2025-01-01 Second release",
    ]);

    $response = $this->get(route('documentation.show', [$document->category, $document]));

    $response->assertOk()
        ->assertSee('<ul class="pl-6 list-disc">', false)
        ->assertSee('2025-01-01 Second release');
});
