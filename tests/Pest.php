<?php

use App\Enums\PartCategory;
use App\Enums\PartType;
use App\Models\Part\Part;
use App\Services\Parser\ParsedPartCollection;
use App\Services\Check\CheckMessage;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\PartChecker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(Tests\TestCase::class)->in('Feature');

/**
 * Runs one part check on LDraw file text or a stored Part.
 *
 * $expected is true when the check passes, a CheckItem when it reports only that item,
 * or the exact list of CheckItems it reports, in order.
 *
 * @param true|CheckItem|array<int, CheckItem> $expected
 */
expect()->extend('toHaveCheckResult', function (true|CheckItem|array $expected, string $check, ?string $filename = null) {
    $checks = app(PartChecker::class)
        ->runSingle(
            "App\\Services\\Check\\PartChecks\\{$check}",
            $this->value instanceof Part ? $this->value : new ParsedPartCollection($this->value),
            $filename,
        )
        ->map(fn (CheckMessage $message) => $message->check)
        ->all();

    if ($expected instanceof CheckItem) {
        expect($checks)->not->toBeEmpty()->each->toBe($expected);
    } else {
        expect($checks)->toBe($expected === true ? [] : $expected);
    }

    return $this;
});

/**
 * Points the Rebrickable CSV reader at a fresh directory holding the given files.
 *
 * @param array<string, array<int, string>> $files lines (header first) keyed by base file name, e.g. 'themes'
 */
function fakeRebrickableCsv(array $files): void
{
    $dir = storage_path('framework/testing/rebrickable-csv');
    File::deleteDirectory($dir);
    File::ensureDirectoryExists($dir);

    foreach ($files as $name => $lines) {
        file_put_contents("{$dir}/{$name}.csv", implode("\r\n", $lines) . "\r\n");
    }

    config(['ldraw.rebrickable_csv_path' => $dir]);
}

/**
 * The bytes of a .tar.gz like Rebrickable's all_downloads archive.
 *
 * @param array<string, string> $files contents keyed by path inside the archive
 */
function rebrickableArchive(array $files): string
{
    $dir = storage_path('framework/testing/rebrickable-archive-' . uniqid());
    File::ensureDirectoryExists($dir);

    try {
        $tar = new PharData("{$dir}/all_downloads.tar");
        foreach ($files as $path => $contents) {
            $tar->addFromString($path, $contents);
        }
        $tar->compress(Phar::GZ);

        return file_get_contents("{$dir}/all_downloads.tar.gz");
    } finally {
        unset($tar);
        File::deleteDirectory($dir);
    }
}

/**
 * An OMR model file for set 6399-1 (by default) using one official part (3001.dat) and one unknown part (99999.dat).
 */
function omrModelFile(string $filename = '6399-1 - Airport Shuttle.mpd', string $author = 'Model Maker [ModelMaker]'): UploadedFile
{
    $text = implode("\r\n", [
        "0 FILE {$filename}",
        '0 Airport Shuttle',
        "0 Name: {$filename}",
        "0 Author: {$author}",
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 cabin.ldr',
        '0 FILE cabin.ldr',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 99999.dat',
    ]) . "\r\n";

    return UploadedFile::fake()->createWithContent($filename, $text);
}

/**
 * A compliant model with a submodel, an embedded part, keywords and history in the main model, under CC BY 4.0.
 */
function compliantOmrModelFile(string $author = 'Model Maker [ModelMaker]'): UploadedFile
{
    $text = implode("\r\n", [
        '0 FILE 6399 - Airport Shuttle.ldr',
        '0 Airport Shuttle',
        '0 Name: 6399 - Airport Shuttle.ldr',
        "0 Author: {$author}",
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '0 !KEYWORDS monorail, airport',
        '',
        '0 !HISTORY 2020-01-02 [ModelMaker] Built',
        '0 !HISTORY 2021-03-04 {Old Author} Fixed colours',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 6399 - cabin.ldr',
        '',
        '0 FILE 6399 - cabin.ldr',
        '0 cabin',
        '0 Name: 6399 - cabin.ldr',
        "0 Author: {$author}",
        '0 !LDRAW_ORG Unofficial_Model',
        '0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt',
        '',
        '0 !THEME Town',
        '0 !KEYWORDS cabin',
        '',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
        '1 4 0 0 0 1 0 0 0 1 0 0 0 1 6399 - 99999.dat',
        '',
        '0 FILE 6399 - 99999.dat',
        '0 Brick 1 x 1 x 9',
        '0 Name: 6399 - 99999.dat',
        '0 Author: Part Maker [PartMaker]',
        '0 !LDRAW_ORG Unofficial_Part',
        '',
        '0 !HISTORY 2022-05-06 [PartMaker] Made',
        '',
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 3001.dat',
    ]) . "\r\n";

    return UploadedFile::fake()->createWithContent('6399-1 - Airport Shuttle.mpd', $text);
}

/**
 * An official torso shortcut template (76382.dat) using a 973 torso and an arm (3818.dat) with one official pattern,
 * plus the official torso 973p01.dat to make a shortcut for.
 *
 * @param ?string $templateBody replaces the template's default body
 * @return array{template: Part, torso: Part, arm: Part, armPattern: Part}
 */
function torsoShortcutParts(?string $templateBody = null): array
{
    $official = fn (string $filename, string $description, PartCategory $category, string $body = '0 body text'): Part => Part::factory()->official()->withBody($body)->createQuietly([
        'filename' => $filename,
        'description' => $description,
        'type' => PartType::Part,
        'category' => $category,
    ]);

    $torso = $official('parts/973p01.dat', 'Minifig Torso with Logo Pattern', PartCategory::MinifigTorso);
    $blankTorso = $official('parts/973.dat', 'Minifig Torso', PartCategory::MinifigTorso);
    $arm = $official('parts/3818.dat', 'Minifig Arm Right', PartCategory::MinifigArm);
    $armPattern = $official('parts/3818p01.dat', 'Minifig Arm Right with Stripe', PartCategory::MinifigArm);
    $armPattern->forceFill(['base_part_id' => $arm->id, 'is_pattern' => true])->saveQuietly();

    $template = $official('parts/76382.dat', 'Minifig Torso Assembly', PartCategory::MinifigUpper, $templateBody ?? implode("\n", [
        '1 16 0 0 0 1 0 0 0 1 0 0 0 1 973.dat',
        '1 16 -15 8 0 1 0 0 0 1 0 0 0 1 3818.dat',
    ]));
    $template->subparts()->attach([$blankTorso->id, $arm->id]);

    return compact('template', 'torso', 'arm', 'armPattern');
}

/**
 * A 32x32 RGBA PNG saved without compression, so lossless optimization always shrinks it.
 */
function uncompressedTexmapPng(): string
{
    $image = imagecreatetruecolor(32, 32);
    imagealphablending($image, false);
    imagesavealpha($image, true);
    for ($y = 0; $y < 32; $y++) {
        for ($x = 0; $x < 32; $x++) {
            imagesetpixel($image, $x, $y, imagecolorallocatealpha($image, $x * 8, $y * 8, 128, ($x + $y) % 128));
        }
    }
    ob_start();
    imagepng($image, null, 0);

    return ob_get_clean();
}

/**
 * @return list<array{red: int, green: int, blue: int, alpha: int}>
 */
function texmapPixels(string $png): array
{
    $image = imagecreatefromstring($png);
    $pixels = [];
    for ($y = 0; $y < imagesy($image); $y++) {
        for ($x = 0; $x < imagesx($image); $x++) {
            $pixels[] = imagecolorsforindex($image, imagecolorat($image, $x, $y));
        }
    }

    return $pixels;
}

/**
 * A small LDConfig that passes every check, with optional extra lines appended.
 *
 * @param list<string> $extra
 */
function ldconfigText(string $name = 'LDConfig.ldr', string $update = '2026-05-29', array $extra = []): string
{
    return implode("\n", [
        '0 LDraw.org Configuration File',
        "0 Name: {$name}",
        '0 Author: LDraw.org',
        "0 !LDRAW_ORG Configuration UPDATE {$update}",
        '',
        '0 // Colour definitions',
        '0 !COLOUR Black CODE 0 VALUE #1B2A34 EDGE #808080',
        '0 !COLOUR Blue CODE 1 VALUE #1E5AA8 EDGE #333333',
        '0 !COLOUR Main_Colour CODE 16 VALUE #FFFF80 EDGE 24',
        '0 !COLOUR Edge_Colour CODE 24 VALUE #7F7F7F EDGE 16',
        '0 !AVATAR CATEGORY "Brick" DESCRIPTION "Brick" PART 1 0 0 0 1 0 0 0 1 "3001.dat"',
        ...$extra,
    ]);
}
