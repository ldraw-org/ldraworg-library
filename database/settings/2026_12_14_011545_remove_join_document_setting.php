<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * The Join LDraw.org page moved to the LDraw CMS.
 */
return new class () extends SettingsMigration {
    public function up(): void
    {
        $this->migrator->deleteIfExists('library.join_document_id');
    }

    public function down(): void
    {
        $this->migrator->add('library.join_document_id', null);
    }
};
