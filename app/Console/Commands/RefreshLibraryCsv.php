<?php

namespace App\Console\Commands;

use App\Jobs\UpdateLibraryCsv;
use Illuminate\Console\Command;

class RefreshLibraryCsv extends Command
{
    protected $signature = 'lib:refresh-csv';

    protected $description = 'Refresh the library CSV file';

    public function handle(): void
    {
        UpdateLibraryCsv::dispatch();
        $this->info('Library CSV refresh queued');
    }
}
