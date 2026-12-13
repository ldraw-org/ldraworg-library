<?php

namespace App\Console\Commands;

use App\Jobs\UpdateOmrCsv;
use Illuminate\Console\Command;

class RefreshOmrCsv extends Command
{
    protected $signature = 'lib:refresh-omr-csv';

    protected $description = 'Refresh the OMR CSV file';

    public function handle(): void
    {
        UpdateOmrCsv::dispatch();
        $this->info('OMR CSV refresh queued');
    }
}
