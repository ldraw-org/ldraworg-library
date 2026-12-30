<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The jobs left in the database queue in June 2026, before the queue moved to Redis. They are never run and cannot be
 * restored.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::table('jobs')
            ->where('created_at', '<', Carbon::parse('2026-07-01')->getTimestamp())
            ->delete();
    }
};
