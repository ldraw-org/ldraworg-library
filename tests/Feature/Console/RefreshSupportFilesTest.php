<?php

use App\Jobs\RebuildUnofficialZip;
use App\Jobs\UpdateLibraryCsv;
use App\Jobs\UpdateOmrCsv;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
});

it('queues the unofficial zip rebuild', function () {
    $this->artisan('lib:refresh-zip')->assertSuccessful();

    Queue::assertPushed(RebuildUnofficialZip::class);
});

it('queues the library csv refresh', function () {
    $this->artisan('lib:refresh-csv')->assertSuccessful();

    Queue::assertPushed(UpdateLibraryCsv::class);
});

it('queues the omr csv refresh', function () {
    $this->artisan('lib:refresh-omr-csv')->assertSuccessful();

    Queue::assertPushed(UpdateOmrCsv::class);
});
