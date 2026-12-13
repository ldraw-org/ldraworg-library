<?php

namespace App\Jobs;

use App\Services\Support\MakeOmrCsv;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DebounceFor;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

#[DebounceFor(300, maxWait: 1800)]
#[Timeout(1800)]
#[Queue('library')]
class UpdateOmrCsv implements ShouldQueue
{
    use Queueable;

    public function handle(MakeOmrCsv $omrCsv): void
    {
        $omrCsv->handle();
    }
}
