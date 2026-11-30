<?php

namespace App\Console\Commands;

use App\Jobs\RebuildUnofficialZip;
use Illuminate\Console\Command;

class RefreshZip extends Command
{
    protected $signature = 'lib:refresh-zip';

    protected $description = 'Refresh the unofficial zip file';

    public function handle(): void
    {
        RebuildUnofficialZip::dispatch();
        $this->info('Unofficial zip rebuild queued');
    }
}
