<?php

namespace App\Jobs;

use App\Services\LDConfig\ColourImageGenerator;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Queue;
use Illuminate\Queue\Attributes\Timeout;

#[Timeout(900)]
#[Queue('maintenance')]
class GenerateColourImages implements ShouldQueue
{
    use Queueable;

    public function handle(ColourImageGenerator $generator): void
    {
        $generator->generate();
    }
}
