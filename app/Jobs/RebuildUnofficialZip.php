<?php

namespace App\Jobs;

use App\Services\Support\ZipFiles;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

#[Timeout(1800)]
#[Queue('library')]
class RebuildUnofficialZip implements ShouldQueue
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
