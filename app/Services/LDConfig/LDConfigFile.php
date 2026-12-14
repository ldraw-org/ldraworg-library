<?php

namespace App\Services\LDConfig;

use App\Models\AltEdgeOverride;
use App\Services\BackupFile;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Support\Facades\Storage;

class LDConfigFile
{
    public const string PATH = 'library/official/LDConfig.ldr';

    /**
     * Generated from LDConfig.ldr by writeLdcfgalt(), never edited by hand.
     */
    public const string LDCFGALT_PATH = 'library/official/LDCfgalt.ldr';

    public function __construct(
        protected LDCfgaltGenerator $generator,
        protected BackupFile $backup,
    ) {
    }

    public function exists(): bool
    {
        return Storage::exists(self::PATH);
    }

    /**
     * The valid lines of the official LDConfig, parsed.
     */
    public function entries(): ParsedPartCollection
    {
        return new ParsedPartCollection(Storage::get(self::PATH))->where('invalid', false);
    }

    /**
     * LDCfgalt.ldr as generated from the official LDConfig and the approved edge exceptions.
     */
    public function ldcfgalt(): string
    {
        return $this->generator->generate(Storage::get(self::PATH) ?? '', $this->overrides());
    }

    /**
     * @return array<int, string> approved LDCfgalt edges keyed by colour code
     */
    public function overrides(): array
    {
        return AltEdgeOverride::orderBy('code')->pluck('edge', 'code')->all();
    }

    /**
     * Writes LDCfgalt.ldr as generated from the official LDConfig, backing up a stored copy that differs. Does nothing without an LDConfig.
     */
    public function writeLdcfgalt(): void
    {
        if (! $this->exists()) {
            return;
        }

        $ldcfgalt = $this->ldcfgalt();
        $old = Storage::get(self::LDCFGALT_PATH);
        if ($old === $ldcfgalt) {
            return;
        }
        if (! is_null($old)) {
            $this->backup->handle('LDCfgalt.ldr', $old);
        }
        Storage::put(self::LDCFGALT_PATH, $ldcfgalt);
    }
}
