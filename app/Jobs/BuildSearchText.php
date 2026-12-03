<?php

namespace App\Jobs;

use App\Models\Part\Part;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

#[Timeout(1800)]
#[Queue('maintenance')]
class BuildSearchText implements ShouldQueue
{
    use Queueable;

    public $timeout = 1800;

    public function handle(): void
    {
        // The search text is not a change to the part, so keep its updated_at
        Part::withoutTimestamps(
            fn () => Part::with(['history', 'keywords'])->lazyById(500)->each(fn (Part $p) => $p->setSearchText())
        );
    }
}
