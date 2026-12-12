<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Makes each uXXXX number reservable once, then relinks every part to the number in its filename: parts submitted
     * or renamed since August 2026 were not linked. Duplicate reservations are merged into the oldest one.
     */
    public function up(): void
    {
        $duplicateNumbers = DB::table('unknown_part_numbers')
            ->select('number')
            ->groupBy('number')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('number');
        foreach ($duplicateNumbers as $number) {
            $ids = DB::table('unknown_part_numbers')->where('number', $number)->orderBy('id')->pluck('id');
            $keptId = $ids->shift();
            DB::table('parts')->whereIn('unknown_part_number_id', $ids)->update(['unknown_part_number_id' => $keptId]);
            DB::table('unknown_part_numbers')->whereIn('id', $ids)->delete();
        }

        Schema::table('unknown_part_numbers', function (Blueprint $table) {
            $table->unique('number');
        });

        $parts = DB::table('parts')
            ->where('filename', 'like', 'parts/u%')
            ->orWhereNotNull('unknown_part_number_id')
            ->get(['id', 'filename', 'user_id', 'unknown_part_number_id']);
        foreach ($parts as $part) {
            $unknownNumberId = null;
            if (preg_match('/^parts\/u([0-9]{4})[^\/]*\.dat$/', $part->filename, $matches)) {
                $number = (int) $matches[1];
                $unknownNumberId = DB::table('unknown_part_numbers')->where('number', $number)->value('id')
                    ?? DB::table('unknown_part_numbers')->insertGetId([
                        'number' => $number,
                        'user_id' => $part->user_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
            }
            if ($unknownNumberId !== $part->unknown_part_number_id) {
                DB::table('parts')->where('id', $part->id)->update(['unknown_part_number_id' => $unknownNumberId]);
            }
        }
    }

    /**
     * Reverse the migrations. The relinked parts and merged reservations are kept.
     */
    public function down(): void
    {
        Schema::table('unknown_part_numbers', function (Blueprint $table) {
            $table->dropUnique(['number']);
        });
    }
};
