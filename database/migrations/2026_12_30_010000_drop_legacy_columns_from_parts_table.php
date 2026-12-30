<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Check results are kept in check_messages and Rebrickable data in rebrickable_parts, nothing uses these columns.
 * Rolling back restores the columns, not their values.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropForeign(['check_message_id']);
            $table->dropColumn(['part_check', 'rebrickable', 'warnings', 'tracker_holds', 'errors', 'check_message_id']);
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->json('part_check')->nullable()->after('can_release');
            $table->json('rebrickable')->nullable()->after('license');
            $table->json('warnings')->nullable()->after('help');
            $table->json('tracker_holds')->nullable()->after('warnings');
            $table->json('errors')->nullable()->after('tracker_holds');
            $table->foreignId('check_message_id')->nullable()->after('search_text')->constrained()->cascadeOnDelete();
        });
    }
};
