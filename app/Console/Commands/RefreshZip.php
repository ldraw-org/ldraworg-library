<?php

namespace App\Console\Commands;

use App\Services\Support\ZipFiles;
use Illuminate\Console\Command;

class RefreshZip extends Command
{
    protected $signature = 'lib:refresh-zip';

    protected $description = 'Refresh the unofficial zip file';

    public function handle(ZipFiles $zipfiles): void
    {
        $zipfiles->rebuildUnofficialZip();
    }
}
