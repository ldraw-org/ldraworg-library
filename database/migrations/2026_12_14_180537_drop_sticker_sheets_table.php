<?php

use App\Models\LdrawColour;
use App\Models\RebrickablePart;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sticker sheets became Rebrickable parts when the StickerSheet model was removed, but its table and the parts
 * column pointing at it stayed. Nothing reads them, and the table's colour key would stop removed colours being
 * deleted. Rolling back restores the empty table and column, not the dropped data.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropForeign('parts_sticker_sheet_id_foreign');
            $table->dropColumn('sticker_sheet_id');
        });
        Schema::dropIfExists('sticker_sheets');
    }

    public function down(): void
    {
        Schema::create('sticker_sheets', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('number')->unique();
            $table->json('rebrickable')->nullable();
            $table->foreignIdFor(LdrawColour::class)->nullable()->constrained();
            $table->json('part_colors')->nullable();
            $table->foreignIdFor(RebrickablePart::class)->nullable()->constrained()->nullOnDelete();
        });
        Schema::table('parts', function (Blueprint $table) {
            $table->foreignId('sticker_sheet_id')->nullable()->constrained()->nullOnDelete();
        });
    }
};
