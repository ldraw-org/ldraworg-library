<?php

namespace App\Console\Commands;

use App\Services\LDConfig\AvatarImporter;
use App\Services\LDConfig\ColourImporter;
use App\Services\LDConfig\LDConfigFile;
use Illuminate\Console\Command;

class UpdateLDConfig extends Command
{
    protected $signature = 'lib:update-ldconfig';

    protected $description = 'Update colours, avatars and the generated LDCfgalt.ldr from the current LDConfig';

    public function handle(ColourImporter $colours, AvatarImporter $avatars, LDConfigFile $ldconfig): void
    {
        $colours->import();
        $avatars->import();
        $ldconfig->writeLdcfgalt();
    }
}
