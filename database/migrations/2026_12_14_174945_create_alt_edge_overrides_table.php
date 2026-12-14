<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Edges in the hand-made LDCfgalt.ldr that the written rules do not give, kept as approved exceptions.
     *
     * @var list<array{code: int, edge: string, value: string, reason: string}>
     */
    protected const array KEPT = [
        ['code' => 296, 'edge' => '#C6C6C6', 'value' => '#ADADAD', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: raised by 10 like Metallic'],
        ['code' => 342, 'edge' => '#575450', 'value' => '#3E3C39', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Metallic_Dark_Grey'],
        ['code' => 30054, 'edge' => '#660000', 'value' => '#330000', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: raised by 10 like a dark Solid colour'],
        ['code' => 10070, 'edge' => '#2E1804', 'value' => '#5F3109', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Canvas_Reddish_Brown'],
        ['code' => 10072, 'edge' => '#494949', 'value' => '#646464', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Dark_Bluish_Grey'],
        ['code' => 10150, 'edge' => '#B1B3B2', 'value' => '#989B99', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: raised by 10'],
        ['code' => 10151, 'edge' => '#E0E0E0', 'value' => '#C8C8C8', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: raised by 10'],
        ['code' => 10288, 'edge' => '#001407', 'value' => '#00451A', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Canvas_Dark_Green'],
        ['code' => 10320, 'edge' => '#3D0009', 'value' => '#720012', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Canvas_Dark_Red'],
        ['code' => 10330, 'edge' => '#59593A', 'value' => '#77774E', 'reason' => 'Kept from the hand-made LDCfgalt.ldr: same edge as Olive_Green'],
    ];

    public function up(): void
    {
        Schema::create('alt_edge_overrides', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('code')->unique();
            $table->string('edge', 7);
            $table->string('value', 7);
            $table->string('reason');
            $table->foreignIdFor(User::class)->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        DB::table('alt_edge_overrides')->insert(
            array_map(fn (array $row): array => [...$row, 'created_at' => $now, 'updated_at' => $now], self::KEPT)
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('alt_edge_overrides');
    }
};
