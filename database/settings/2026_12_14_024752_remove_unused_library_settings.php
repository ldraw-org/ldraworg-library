<?php

use Spatie\LaravelSettings\Migrations\SettingsMigration;

/**
 * These settings were never read by the application. LDView options are hardcoded in the renderer.
 */
return new class () extends SettingsMigration {
    /**
     * @var list<string>
     */
    protected array $settings = [
        'library.ldview_options',
        'library.default_render_views',
        'library.max_thumb_height',
        'library.max_thumb_width',
        'library.allowed_header_metas',
        'library.allowed_body_metas',
        'library.pattern_codes',
    ];

    public function up(): void
    {
        foreach ($this->settings as $setting) {
            $this->migrator->deleteIfExists($setting);
        }
    }

    public function down(): void
    {
        $this->migrator->add('library.ldview_options', []);
        $this->migrator->add('library.default_render_views', []);
        $this->migrator->add('library.max_thumb_height', 75);
        $this->migrator->add('library.max_thumb_width', 35);
        $this->migrator->add('library.allowed_header_metas', []);
        $this->migrator->add('library.allowed_body_metas', []);
        $this->migrator->add('library.pattern_codes', []);
    }
};
