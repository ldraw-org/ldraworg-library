<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('rebrickable_parts', function (Blueprint $table) {
            $table->json('first_sets')->nullable()->after('print_of');
        });
    }

    public function down(): void
    {
        Schema::table('rebrickable_parts', function (Blueprint $table) {
            $table->dropColumn('first_sets');
        });
    }
};
