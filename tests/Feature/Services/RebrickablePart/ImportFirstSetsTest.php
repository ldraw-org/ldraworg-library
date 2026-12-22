<?php

use App\Models\RebrickablePart;
use App\Services\RebrickablePart\ImportFirstSets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

/**
 * Fakes the downloads for one print, 3001pr0001.
 *
 * @param array<string, array{0: int, 1: int}> $sets year and pieces keyed by set number, each holding the print
 * @param array<string, array<int, string>> $files extra or replacement files
 */
function fakeSetsHoldingPrint(array $sets, array $files = []): void
{
    $rows = ['sets' => [], 'inventories' => [], 'parts' => []];
    $inventory = 0;
    foreach ($sets as $number => [$year, $pieces]) {
        $inventory++;
        $rows['sets'][] = "{$number},Set,{$year},1,{$pieces},";
        $rows['inventories'][] = "{$inventory},1,{$number}";
        $rows['parts'][] = "{$inventory},3001pr0001,4,1,False,";
    }

    fakeRebrickableCsv([
        'sets' => ['set_num,name,year,theme_id,num_parts,img_url', ...$rows['sets']],
        'inventories' => ['id,version,set_num', ...$rows['inventories'], ...$files['inventories'] ?? []],
        'inventory_parts' => ['inventory_id,part_num,color_id,quantity,is_spare,img_url', ...$rows['parts'], ...$files['inventory_parts'] ?? []],
        'inventory_minifigs' => ['inventory_id,fig_num,quantity', ...$files['inventory_minifigs'] ?? []],
    ]);
}

beforeEach(function () {
    Http::preventStrayRequests();
    $this->print = RebrickablePart::create(['number' => '3001pr0001', 'name' => 'Print', 'print_of' => '3001']);
    $this->firstSets = fn (): array => array_column($this->print->fresh()->first_sets ?? [], 'number');
});

it('stores the ten earliest sets, the largest first within a year', function () {
    $sets = ['9000-1' => [1995, 500]];
    foreach (range(1, 9) as $i) {
        $sets["600{$i}-1"] = [1990, $i * 10];
    }
    fakeSetsHoldingPrint([...$sets, '1000-1' => [1996, 9999]]);

    expect(app(ImportFirstSets::class)->handle())->toBe(1)
        ->and(($this->firstSets)())->toBe(['6009', '6008', '6007', '6006', '6005', '6004', '6003', '6002', '6001', '9000'])
        ->and(app(ImportFirstSets::class)->handle())->toBe(0);
});

it('writes a series as one number and keeps the variant of a number reused in another year', function () {
    fakeSetsHoldingPrint(['71001-3' => [2013, 5], '71001-4' => [2013, 6], '600-2' => [1978, 50]]);
    file_put_contents(config('ldraw.rebrickable_csv_path') . '/sets.csv', "600-1,Older,1970,1,20,\r\n71001-1,First,2013,1,5,\r\n", FILE_APPEND);

    app(ImportFirstSets::class)->handle();

    expect(($this->firstSets)())->toBe(['600-2', '71001']);
});

it('counts sets holding the print in a minifig, and only the newest inventory of a set', function () {
    fakeSetsHoldingPrint(['6000-1' => [1990, 5]], [
        'inventories' => ['50,2,6000-1', '60,1,fig-000001'],
        'inventory_parts' => ['60,3001pr0001,4,1,False,'],
        'inventory_minifigs' => ['50,fig-000001,1'],
    ]);
    app(ImportFirstSets::class)->handle();
    expect(($this->firstSets)())->toBe(['6000']);

    fakeSetsHoldingPrint(['6000-1' => [1990, 5]], ['inventories' => ['50,2,6000-1']]);
    app(ImportFirstSets::class)->handle();
    expect(($this->firstSets)())->toBe([]);
});

it('leaves out the sets Rebrickable makes up for parts without a real one', function () {
    fakeSetsHoldingPrint(['8613-1' => [2004, 1], 'KANOKA-1' => [2003, 90]]);
    $sets = config('ldraw.rebrickable_csv_path') . '/sets.csv';
    file_put_contents($sets, str_replace('KANOKA-1,Set,2003,1,', 'KANOKA-1,Set,2003,746,', file_get_contents($sets)));

    app(ImportFirstSets::class)->handle();

    expect(($this->firstSets)())->toBe(['8613']);
});
