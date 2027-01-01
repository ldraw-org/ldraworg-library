<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Base part mismatch warnings no longer end with a point near the largest difference. Dropping it from the stored
 * ones keeps those a user dismissed dismissed, as a recheck only does when the details are the same.
 */
return new class () extends Migration {
    public function up(): void
    {
        DB::table('check_messages')
            ->where('check', 'warning.basepartmismatch')
            ->update(['value' => DB::raw("REGEXP_REPLACE(`value`, '(, largest difference)? near [-0-9. ]+$', '')")]);
    }
};
