<?php

use App\Enums\License;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\Omr\Theme;
use App\Models\User;
use App\Services\Support\MakeOmrCsv;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use League\Csv\Reader;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake();
    Storage::fake(config('media-library.disk_name'));
    Theme::create(['id' => 1, 'name' => 'Town']);
    $this->set = Set::create(['number' => '6399-1', 'name' => 'Airport Shuttle', 'year' => 1990, 'rb_url' => '', 'theme_id' => 1]);
});

/**
 * @return list<array<string, string>>
 */
function omrCsvRows(): array
{
    app(MakeOmrCsv::class)->handle();

    $reader = Reader::fromString(Storage::get('library/omr.csv'));
    $reader->setHeaderOffset(0);

    return iterator_to_array($reader->getRecords(), false);
}

function omrCsvModel(Set $set, array $attributes = [], bool $withFile = true): OmrModel
{
    $model = OmrModel::create([
        'user_id' => User::factory()->create()->id,
        'set_id' => $set->id,
        'approved' => true,
        'alt_model' => false,
        'missing_parts' => false,
        'missing_patterns' => false,
        'missing_stickers' => false,
        'notes' => ['notes' => ''],
        'license' => License::CC_BY_4,
        ...$attributes,
    ]);
    if ($withFile) {
        $model->addMediaFromString('0 Model')->usingFilename($model->filename())->toMediaCollection('file');
    }

    return $model;
}

it('writes a row with the missing flags and model file url for each model', function () {
    $main = omrCsvModel($this->set, ['missing_stickers' => true]);
    $alt = omrCsvModel($this->set, ['alt_model' => true, 'alt_model_name' => 'Plane B', 'missing_parts' => true, 'missing_patterns' => true]);

    expect(omrCsvRows())->toBe([
        [
            'set_number' => '6399-1',
            'set_name' => 'Airport Shuttle',
            'model_name' => 'Main Model',
            'model_url' => $main->getFirstMedia('file')->getUrl(),
            'missing_parts' => 'false',
            'missing_patterns' => 'false',
            'missing_stickers' => 'true',
        ],
        [
            'set_number' => '6399-1',
            'set_name' => 'Airport Shuttle',
            'model_name' => 'Plane B',
            'model_url' => $alt->getFirstMedia('file')->getUrl(),
            'missing_parts' => 'true',
            'missing_patterns' => 'true',
            'missing_stickers' => 'false',
        ],
    ]);
});

it('excludes models without a model file', function () {
    omrCsvModel($this->set, withFile: false);

    expect(omrCsvRows())->toBe([]);
});
