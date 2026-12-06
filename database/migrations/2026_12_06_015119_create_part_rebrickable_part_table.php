<?php

use App\Models\Part\Part;
use App\Models\RebrickablePart;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Every Rebrickable part an LDraw part is tied to, from the Rebrickable downloads or added by hand.
 * parts.rebrickable_part_id stays as the preferred one, used for the external site keywords.
 */
return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('part_rebrickable_part', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Part::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(RebrickablePart::class)->constrained()->cascadeOnDelete();
            $table->boolean('is_manual')->default(false);
            $table->unique(['part_id', 'rebrickable_part_id']);
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->boolean('rebrickable_part_preferred_manual')->default(false)->after('rebrickable_part_id');
        });

        DB::statement(
            'INSERT INTO part_rebrickable_part (part_id, rebrickable_part_id, is_manual) '
            . 'SELECT id, rebrickable_part_id, 0 FROM parts WHERE rebrickable_part_id IS NOT NULL'
        );
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('rebrickable_part_preferred_manual');
        });

        Schema::dropIfExists('part_rebrickable_part');
    }
};
