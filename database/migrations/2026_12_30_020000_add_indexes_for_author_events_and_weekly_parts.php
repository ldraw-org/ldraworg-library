<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets the events of one author be read newest first without a sort, and the parts of one week be found without
 * reading every part.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('part_events', function (Blueprint $table) {
            $table->index(['user_id', 'created_at']);
        });
        // The new index also serves the user_id foreign key
        Schema::table('part_events', function (Blueprint $table) {
            $table->dropIndex(['user_id']);
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->index('week');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropIndex(['week']);
        });

        Schema::table('part_events', function (Blueprint $table) {
            $table->index('user_id');
        });
        Schema::table('part_events', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'created_at']);
        });
    }
};
