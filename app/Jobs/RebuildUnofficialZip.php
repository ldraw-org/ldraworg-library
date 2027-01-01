<?php

namespace App\Jobs;

use App\Services\Support\ZipFiles;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\UniqueFor;

#[Timeout(1800)]
#[Queue('library')]
#[UniqueFor(3600)]
class RebuildUnofficialZip implements ShouldQueue, ShouldBeUniqueUntilProcessing
{
    use Queueable;

    /**
     * Execute the job.
     */
    public function handle(ZipFiles $zipfiles): void
    {
        $zipfiles->rebuildUnofficialZip();
    }
}
