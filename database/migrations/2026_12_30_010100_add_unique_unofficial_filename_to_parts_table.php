<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The unique index on filename and part_release_id allows any number of unofficial parts with the same filename, as
 * their part_release_id is null. This index holds the filename of unofficial parts only.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::statement(
            'CREATE UNIQUE INDEX parts_unofficial_filename_unique ON parts '
            . '((CASE WHEN part_release_id IS NULL THEN filename END))'
        );
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropIndex('parts_unofficial_filename_unique');
        });
    }
};
