<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ldraw_colour_id held the colour's LDraw code, not the id of an ldraw_colours row, so it is renamed and given the type
 * of ldraw_colours.code. The table also gets a primary key and foreign keys.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::table('rebrickable_parts_sets')
            ->whereNotIn('rebrickable_part_id', DB::table('rebrickable_parts')->select('id'))
            ->orWhereNotIn('set_id', DB::table('sets')->select('id'))
            ->delete();

        Schema::table('rebrickable_parts_sets', function (Blueprint $table) {
            $table->renameColumn('ldraw_colour_id', 'ldraw_colour_code');
        });
        Schema::table('rebrickable_parts_sets', function (Blueprint $table) {
            $table->integer('ldraw_colour_code')->nullable()->change();
            $table->id()->first();
            $table->foreign('rebrickable_part_id')->references('id')->on('rebrickable_parts')->cascadeOnDelete();
            $table->foreign('set_id')->references('id')->on('sets')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('rebrickable_parts_sets', function (Blueprint $table) {
            $table->dropForeign(['rebrickable_part_id']);
            $table->dropForeign(['set_id']);
            $table->dropColumn('id');
            $table->unsignedBigInteger('ldraw_colour_code')->nullable()->change();
        });
        Schema::table('rebrickable_parts_sets', function (Blueprint $table) {
            $table->renameColumn('ldraw_colour_code', 'ldraw_colour_id');
        });
    }
};
