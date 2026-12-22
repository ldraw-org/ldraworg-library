<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nothing ever set the flag automatically, so only a few parts had it. The Colour Combination keyword marks parts
 * with moulded in colours instead. Rolling back restores the column, not its values.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('is_dual_mould');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->boolean('is_dual_mould')->default(false)->after('is_composite');
        });
    }
};
