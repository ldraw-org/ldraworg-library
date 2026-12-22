<?php

use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Models\LdrawColour;
use App\Models\Part\Part;
use App\Models\Part\UnknownPartNumber;
use App\Models\User;
use App\Services\Check\CheckMessage;
use App\Services\Check\Contracts\CheckItem;
use App\Services\Check\Enums\PartError;
use App\Services\Check\PartChecker;
use App\Services\Check\Adapters\PartModelAdapter;
use App\Services\Check\Enums\PartAutomatedHold;
use App\Services\Check\Enums\PartWarning;
use App\Services\Check\PartChecks\HasRequiredHeaderMeta;
use App\Services\Check\PartChecks\NoIdenticalLines;
use App\Services\Check\PartChecks\NoOverlappingPolygons;
use App\Services\Check\PartChecks\StickerColorWarning;
use App\Services\Check\PartChecks\UnknownPartNumberReserved;
use App\Services\Check\PartChecks\ValidBodyMeta;
use App\Services\Parser\ParsedPartCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    User::factory()->create([
        'name' => 'TestUser',
        'realname' => 'Test User',
    ]);
    User::factory()->create([
        'name' => 'TestUser2',
        'realname' => 'Test User 2',
    ]);
    LdrawColour::factory()->create([
        'code' => '16',
    ]);
    LdrawColour::factory()->create([
        'code' => '24',
    ]);
});

describe('part check', function () {
    test('check HasRequiredHeaderMeta', function (string $input, array $expected) {
        $lines = [
            'description' => '0 Test Description',
            'name' => '0 Name: 123.dat',
            'author' => '0 Author: Test User [TestUser]',
            'type' => '0 !LDRAW_ORG Unofficial_Part',
            'license' => License::CC_BY_4->ldrawString(),
        ];
        unset($lines[$input]);
        $text = implode("\n", $lines);

        $result = app(PartChecker::class)->runSingle(HasRequiredHeaderMeta::class, new ParsedPartCollection($text));

        expect($result->map(fn (CheckMessage $message) => [$message->check, $message->value])->all())->toBe($expected);
    })->with([
        'missing description' => ['description', [[PartError::MissingHeaderMeta, 'Description']]],
        'missing name' => ['name', [[PartError::MissingHeaderMeta, 'Name:']]],
        'missing author' => ['author', [[PartError::AuthorInvalid, null]]],
        'missing type' => ['type', [[PartError::MissingHeaderMeta, '!LDRAW_ORG']]],
        'missing license' => ['license', [[PartError::MissingHeaderMeta, '!LICENSE']]],
        'nothing required missing' => ['cmdline', []],
    ]);

    test('check LibraryApprovedDescription', function (string $input, true|CheckItem|array $expected) {
        $text = "0 {$input}\n0 Name: 123.dat";
        expect($text)->toHaveCheckResult($expected, 'LibraryApprovedDescription');
    })->with([
        'valid plain text description' => ["This Is A Test Description", true],
        'valid unicode description' => ["Some Chars are ෴ Approved ", true],
        'invalid unicode description' => ["Some Chars are \t not Approved ", PartError::InvalidDescription],
    ]);

    test('check PatternPartDescription', function (string $name, string $desc, true|CheckItem|array $expected) {
        $text = "0 {$desc}\n0 Name: {$name}\n0 !LDRAW_ORG Unofficial_Part";
        expect($text)->toHaveCheckResult($expected, 'PatternPartDescription');
    })->with([
        'pattern with invalid description' => ["3001p01.dat", "Brick Test", PartError::PatternNotInDescription],
        'pattern with valid description' => ["3001p01.dat", "Brick Test with Pattern", true],
        'compound pattern with valid description' => ["3001p01c01.dat", "Brick Test with Pattern", true],
        'pattern with parenthetical after description' => ["3001p01.dat", "Brick Test with Pattern (Needs Work)", true],
        'excluded category' => ["3001p01.dat", "Sticker Test", true],
        'non-pattern' => ["3001s01.dat", "This Is A Test Description", true],
    ]);

    test('check author is registered', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: test.dat\n0 Author: {$input}\n0 !LDRAW_ORG Unofficial_Part\n0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt";
        expect($text)->toHaveCheckResult($expected, 'HasRequiredHeaderMeta');
    })->with([
        'not in users' => ['Ole Kirk Christiansen [DaOGLego]', PartError::AuthorInvalid],
        'only real name' => ['Test User', true],
        'only user name' => ['[TestUser]', true],
        'in users, both' => ['Test User [TestUser]', true],
        'in users, realname wrong' => ['Test Tool [TestUser]', true],
        'username wrong, realname of a user' => ['Test User [TestTool]', PartError::AuthorInvalid],
    ]);

    test('check NameAndPartType', function (string $name, PartType $type, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: {$name}\n{$type->ldrawString(true)}";
        expect($text)->toHaveCheckResult($expected, 'NameAndPartType');
    })->with([
        'valid, no folder' => ['test.dat', PartType::Part, true],
        'valid, with folder' => ['s\\test.dat', PartType::Subpart, true],
        'invalid, no folder' => ['test.dat', PartType::Subpart, PartError::NameTypeMismatch],
        'invalid, with folder' => ['s\\test.dat', PartType::Primitive, PartError::NameTypeMismatch],
    ]);

    test('check DescriptionModifier', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'DescriptionModifier');
    })->with([
        'subpart, no tilde' => [
            "0 Brick Test Description\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Subpart->ldrawString(true),
            PartError::NoTildeForSubpart
        ],
        'subpart, tilde not first' => [
            "0 =~Brick Test Description\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Subpart->ldrawString(true),
            PartError::NoTildeForSubpart
        ],
        'subpart, tilde only' => [
            "0 ~Brick Test Description\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Subpart->ldrawString(true),
            true
        ],
        'subpart, tilde first' => [
            "0 ~|Brick Test Description\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Subpart->ldrawString(true),
            true
        ],
        'alias, no equals' => [
            "0 Brick Test Description\n" .
            "0 Name: 1test.dat\n" .
            PartType::Part->ldrawString(true) . ' ' . PartTypeQualifier::Alias->value,
            PartError::NoEqualsForAlias
        ],
        'alias, equals' => [
            "0 =Brick Test Description\n" .
            "0 Name: 1test.dat\n" .
            PartType::Part->ldrawString(true) . ' ' . PartTypeQualifier::Alias->value,
            true
        ],
        'alias, equals with tilde' => [
            "0 ~=Brick Test Description\n" .
            "0 Name: 1test.dat\n" .
            PartType::Part->ldrawString(true) . ' ' . PartTypeQualifier::Alias->value,
            true
        ],
        'moved, no tilde' => [
            "0 Moved to 123\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Part->ldrawString(true),
            PartError::NoTildeForMovedObsolete
        ],
        'moved, tilde not first' => [
            "0 =~Moved to 123\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Part->ldrawString(true),
            PartError::NoTildeForMovedObsolete
        ],
        'moved, tilde' => [
            "0 ~Moved to 123\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Part->ldrawString(true),
            true
        ],
        'obsolete, no tilde' => [
            "0 Brick Test Description (Obsolete)\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Part->ldrawString(true) . "\n" .
            PartCategory::Obsolete->ldrawString(),
            PartError::NoTildeForMovedObsolete
        ],
        'obsolete, tilde' => [
            "0 ~Brick Test Description (Obsolete)\n" .
            "0 Name: s\\1test.dat\n" .
            PartType::Part->ldrawString(true) . "\n" .
            PartCategory::Obsolete->ldrawString(),
            true
        ],
        'third party, no pipe' => [
            "0 Brick Test Description\n" .
            "0 Name: t1000.dat\n" .
            PartType::Part->ldrawString(true),
            PartError::NoPipeForThirdParty
        ],
        'third party, pipe' => [
            "0 |Brick Test Description\n" .
            "0 Name: t1000.dat\n" .
            PartType::Part->ldrawString(true),
            true
        ],
        'third party, pipe with tilde' => [
            "0 ~|Brick Test Description\n" .
            "0 Name: t1000.dat\n" .
            PartType::Part->ldrawString(true),
            true
        ],
        'space after the prefix' => [
            "0 | Brick Test Description\n" .
            "0 Name: t1000.dat\n" .
            PartType::Part->ldrawString(true),
            true
        ],
    ]);

    test('check AliasInParts', function (PartType $input, true|CheckItem|array $expected) {
        $text = "0 Test\n{$input->ldrawString(true)} " . PartTypeQualifier::Alias->value;
        expect($text)->toHaveCheckResult($expected, 'AliasInParts');
    })->with([
        'in parts folder' => [PartType::Part, true],
        'not in parts folder' => [PartType::Subpart, PartError::AliasNotInParts],
    ]);

    test('check FlexibleSectionIsPart', function (PartType $input, true|CheckItem|array $expected) {
        $text = "0 Test\n{$input->ldrawString(true)} " . PartTypeQualifier::FlexibleSection->value;
        expect($text)->toHaveCheckResult($expected, 'FlexibleSectionIsPart');
    })->with([
        'is part' => [PartType::Part, true],
        'not part' => [PartType::Shortcut, PartError::FlexSectionNotPart],
    ]);

    test('check FlexibleHasCorrectSuffix', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Brick Test\n0 Name: {$input}\n". PartType::Part->ldrawString(true) . " " . PartTypeQualifier::FlexibleSection->value;
        expect($text)->toHaveCheckResult($expected, 'FlexibleHasCorrectSuffix');
    })->with([
        'correct suffix' => ['12345k01.dat', true],
        'incorrect, no suffix' => ['12345.dat', PartError::FlexSectionIncorrectSuffix],
        'incorrect, too many suffix chars' => ['12345k0100.dat', PartError::FlexSectionIncorrectSuffix],
    ]);

    test('check BfcIsCcw', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Brick Test\n0 BFC CERTIFY {$input}";
        expect($text)->toHaveCheckResult($expected, 'BfcIsCcw');
    })->with([
        'not approved CW' => ["CW", PartError::BfcNotCcw],
        'not approved blank' => ["", PartError::BfcNotCcw],
        'approved' => ["CCW", true],
    ]);

    test('check CategoryIsValid', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'CategoryIsValid');
    })->with([
        'valid description category only' => ["0 " . PartCategory::Minifig->value . " Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part", true],
        'valid category meta only' => ["0 Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY " . PartCategory::Minifig->value, true],
        'valid both' => ["0 " . PartCategory::Minifig->value . " Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY " . PartCategory::MinifigAccessory->value, true],
        'invalid description, no meta' => ["0 " . PartCategory::SheetCardboard->value . " Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part", PartError::CategoryInvalid],
        'not a part' => ["0 Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Primitive", true],
    ]);

    test('check part ObsoletePartIsValid', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'ObsoletePartIsValid');
    })->with([
        'proper, end of description' => ["0 Test (Obsolete)\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY Obsolete", true],
        'proper, entire description' => ["0 ~Obsolete file\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY Obsolete", true],
        'proper, not in parts folder' => ["0 ~Obsolete file\n0 !LDRAW_ORG Unofficial_Primitive", true],
        'improper, no category' => ["0 Test (Obsolete)\n0 !LDRAW_ORG Unofficial_Part", PartError::ImproperObsolete],
        'improper, wrong category' => ["0 Test (Obsolete)\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY Bar", PartError::ImproperObsolete],
        'improper, wrong description' => ["0 Test\n0 !LDRAW_ORG Unofficial_Part\n0 !CATEGORY Obsolete", PartError::ImproperObsolete],
    ]);

    test('check PatternHasSetKeyword', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'PatternHasSetKeyword');
    })->with([
        'has set' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Set 1001", true],
        'has cmf' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS cmf", true],
        'has cmf with series' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS CMF Series 4", true],
        'has bam' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Build-A-Minifigure", true],
        'colour combination' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Colour Combination", true],
        'keyword missing' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Billund, LEGO House", PartError::NoSetKeywordForPattern],
        'no keywords' => ["0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part", PartError::NoSetKeywordForPattern],
        'not a pattern' => ["0 Brick Test\n0 Name: 3001.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Billund, LEGO House", true],
        'excluded category modulex' => ["0 Modulex Test\n0 Name: 3001.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Billund, LEGO House", true],
        'excluded category moved' => ["0 ~Moved to 3001p02\n0 Name: 3001.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS Billund, LEGO House", true],
        'not a part' => ["0 Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Primitive", true],
    ]);

    test('test HistoryIsValid', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'HistoryIsValid');
    })->with([
        'invalid history, one line' => ["0 Test\n0 !HISTORY 2025-03-02 [] Test", PartError::HistoryInvalid],
        'invalid history, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 [Test] Comment\n0 !HISTORY 202303-03 [Test] Comment2", PartError::HistoryInvalid],
        'valid history, no lines' => ["0 Test\n0 Name: 3001.dat", true],
        'valid history, one line' => ["0 Test\n0 !HISTORY 2023-03-03 [Test] Comment\n", true],
        'valid history, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 [Test] Comment\n0 !HISTORY 2023-03-03 [Test] Comment2", true],
    ]);

    test('test HistoryUserIsRegistered', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'HistoryUserIsRegistered');
    })->with([
        'invalid history username, one line' => ["0 Test\n0 !HISTORY 2025-03-02 [Invalid] Test", PartError::HistoryAuthorNotRegistered],
        'invalid history username, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 [TestUser] Comment\n0 !HISTORY 2023-03-03 [Invalid] Comment2", PartError::HistoryAuthorNotRegistered],
        'invalid history realname, one line' => ["0 Test\n0 !HISTORY 2025-03-02 {Not A User} Test", PartError::HistoryAuthorNotRegistered],
        'invalid history realname, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 [TestUser] Comment\n0 !HISTORY 2023-03-03 {Not A User} Comment2", PartError::HistoryAuthorNotRegistered],
        'invalid history username in realname format' => ["0 Test\n0 !HISTORY 2023-03-03 {TestUser} Comment", PartError::HistoryAuthorNotRegistered],
        'valid history user, no lines' => ["0 Test\n0 Name: 3001.dat", true],
        'valid history username, one line' => ["0 Test\n0 !HISTORY 2023-03-03 [TestUser] Comment", true],
        'valid history username, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 [TestUser] Comment\n0 !HISTORY 2023-03-03 [TestUser2] Comment2", true],
        'valid history realname, one line' => ["0 Test\n0 !HISTORY 2023-03-03 {Test User} Comment\n", true],
        'valid history realname, multi line' => ["0 Test\n0 !HISTORY 2023-03-03 {Test User} Comment\n0 !HISTORY 2023-03-03 {Test User 2} Comment2", true],
    ]);

    test('check LibraryApprovedName', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Name: {$input}";
        expect($text)->toHaveCheckResult($expected, 'LibraryApprovedName');
    })->with([
        'valid' => ["test.dat", true],
        'valid with forward slash' => ["s\\1001.dat", true],
        'invalid' => ["!!.dat", PartError::PartNameInvalid],
        'invalid, upper case' => ["3001A.dat", PartError::PartNameInvalid],
        'invalid, space' => ["30 01.dat", PartError::PartNameInvalid],
    ]);

    test('check NameFileNameMatch', function (string $name, string $filename, true|CheckItem|array $expected) {
        $text = "0 Name: {$name}";
        expect($text)->toHaveCheckResult($expected, 'NameFileNameMatch', $filename);
    })->with([
        'match' => ['test.dat', 'test.dat', true],
        'match, with folder' => ['s\test.dat', 'test.dat', true],
        'no match' => ['test.dat', 'stest.dat', PartError::NameAndFilenameNotEqual],
    ]);

    test('check UnknownPartNumber', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Name: {$input}";
        expect($text)->toHaveCheckResult($expected, 'UnknownPartNumber');
    })->with([
        'not approved' => ['x999.dat', PartError::UnknownPartNumberName],
        'approved' => ['u9999.dat', true],
    ]);

    test('check line allowed body meta', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 test.dat\n{$input}";
        expect($text)->toHaveCheckResult($expected, 'ValidBodyMeta');
    })->with([
        'header meta in body' => ['0 !KEYWORDS blah', PartError::InvalidLineType0],
        'name in body' => ['0 Name: 456.dat', PartError::InvalidLineType0],
        'approved Comment' => ['0 // blah blah blah', true],
        'approved BFC' => ['0 BFC NOCLIP', true],
    ]);

    test('valid line', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n{$input}";
        expect($text)->toHaveCheckResult($expected, 'ValidLines');
    })->with([
        'valid type 0' => ["0 // Free for comment 112341904.sfsfkajf", true],
        'empty type 0 is treated as blank' => ["0", true],
        'valid type 1' => ["1  16  0.01 -.01 1  10 0 0 0 1 0 0 0 10  test.dat", true],
        'valid type 1, direct colour' => ["1  0x2123456  0.01 -.01 1  10 0 0 0 1 0 0 0 10  test.dat", true],
        'valid type 2' => ["2  24  1 0.01 -0.01  1 0.23456 -.12341", true],
        'valid type 3' => ["3  16  1 0.01 -0.01  1 0.23456 -.12341  1 0 0", true],
        'valid type 4' => ["4  16  0 0 0  1 -.01 0  1 10 0  0 1 0", true],
        'valid type 5' => ["5  24  1 0.01 -0.01  1 0.23456 -.12341  1 0 0  0 0 0", true],
        'valid blank line' => ["", true],
        'type 1, too few numbers' => ["1 16 0 0 0 1 0 0 0 1 0 0 test.dat", PartError::LineInvalid],
        'type 2, too many numbers' => ["2  24  0.01 -0.01 1  0.23456789 -.12341234 1  0", PartError::LineInvalid],
        'type 3, too many numbers' => ["3  16  0.01 -0.01 1  0.23456789 -.12341234 1  0 0 0 0", PartError::LineInvalid],
        'type 4, too many numbers' => ["4  16  0.01 -0.01 1  0.23456789 -.12341234 1  0 0 0 0 0 0 0", PartError::LineInvalid],
        'type 5, too many numbers' => ["5  24  0.01 -0.01 1  0.23456789 -.12341234 1  0 0 0 0 0 0 0", PartError::LineInvalid],
        'scientific notation' => ["2  16  1 0.01 -0.01  1e10 0.23456789 -.12341234", PartError::LineInvalid],
        'decimal number for colour' => ["3  1.2  1 0.01 -0.01  1 0.23456789 -.12341234  1 0 0", PartError::LineInvalid],
        'letter instead of number' => ["4  1  1 a -0.01  1 0.23456789 -.12341234  1 0 0  0 0 0", PartError::LineInvalid],
        'malformed number' => ["4  16  1 1 .-01  1 0.23456789 -.12341234  1 0 0  0 0 0", PartError::LineInvalid],
        'unknown line type' => ["6  16  1 0.01 -0.01  1 0.23456789 -.12341234  1 0 0  0 0 0", PartError::LineInvalid],
        'colour code not in LDConfig' => ["3 30000 1 0 0 0 1 0 -1 0 0", [PartError::InvalidLineColor]],
        'type 1, colour 24' => ["1 24 0 0 0 1 0 0 0 1 0 0 0 1 test.dat", [PartError::InvalidColor24]],
        'type 3, colour 24' => ["3 24 1 0 0 0 1 0 -1 0 0", [PartError::InvalidColor24]],
        'type 4, colour 24' => ["4 24 1 1 0 1 -1 0 -1 -1 0 -1 1 0", [PartError::InvalidColor24]],
        'type 2, colour 16' => ["2 16 1 0 0 0 1 0", [PartError::InvalidColoredLines]],
        'type 5, colour 16' => ["5 16 0 1 0 0 -1 0 1 0 0 -1 0 0", [PartError::InvalidColoredLines]],
        'singular matrix' => ["1 16 0 0 0 1 0 0 0 0 0 0 0 1 test.dat", [PartError::RotationMatrixIsSingular]],
        'type 2, identical points' => ["2 24 0 0 1.234 0 0 1.234", [PartError::IdenticalPoints]],
        'type 3, identical points 1, 2' => ["3 16 0 0 0 0 0 0 1 1 0", [PartError::IdenticalPoints]],
        'type 3, identical points 2, 3' => ["3 16 0 0 0 -1 1 0 -1 1 0", [PartError::IdenticalPoints]],
        'type 3, identical points 3, 1' => ["3 16 0 0 0 -1 1 0 0 0 0", [PartError::IdenticalPoints]],
        'type 3, angle too small 1, 2, 3' => ["3 16 1 0.0001 0 -1 0 0 1 0 0", [PartError::PointsColinear]],
        'type 3, angle too small 2, 3, 1' => ["3 16 1 0 0 1 0.0001 0 -1 0 0", [PartError::PointsColinear]],
        'type 3, angle too small 3, 1, 2' => ["3 16 -1 0 0 1 0 0 1 0.0001 0", [PartError::PointsColinear]],
        'type 3, angle too large 1, 2, 3' => ["3 16 -1 0 0 1 0 0 2 0.0001 0", [PartError::PointsColinear]],
        'type 3, angle too large 2, 3, 1' => ["3 16 2 0.0001 0 -1 0 0 1 0 0", [PartError::PointsColinear]],
        'type 3, angle too large 3, 1, 2' => ["3 16 1 0 0 2 0.0001 0 -1 0 0", [PartError::PointsColinear]],
        'type 4, identical points 1, 2' => ["4 16 1 1 0 1 1 0 -1 -1 0 -1 1 0", [PartError::IdenticalPoints]],
        'type 4, identical points 2, 3' => ["4 16 1 1 0 1 -1 0 1 -1 0 -1 1 0", [PartError::IdenticalPoints]],
        'type 4, identical points 3, 4' => ["4 16 1 1 0 1 -1 0 -1 -1 0 -1 -1 0", [PartError::IdenticalPoints]],
        'type 4, identical points 4, 1' => ["4 16 1 1 0 1 -1 0 -1 -1 0 1 1 0", [PartError::IdenticalPoints]],
        'type 4, identical points 1, 3' => ["4 16 1 1 0 1 -1 0 1 1 0 -1 1 0", [PartError::IdenticalPoints]],
        'type 4, identical points 4, 2' => ["4 16 1 1 0 1 -1 0 -1 -1 0 1 -1 0", [PartError::IdenticalPoints]],
        'type 4, angle too large 1, 2, 3' => ["4 16 1 0 0 0 -0.0001 0 -1 0 0 0 1 0", [PartError::PointsColinear]],
        'type 4, angle too large 2, 3, 4' => ["4 16 0 1 0 1 0 0 0 -0.0001 0 -1 0 0", [PartError::PointsColinear]],
        'type 4, angle too large 3, 4, 1' => ["4 16 -1 0 0 0 1 0 1 0 0 0 -0.0001 0", [PartError::PointsColinear]],
        'type 4, angle too large 4, 1, 2' => ["4 16 0 -0.0001 0 -1 0 0 0 1 0 1 0 0", [PartError::PointsColinear]],
        'type 4, angle too small 1, 2, 3' => ["4 16 -0.001 0 0 0 15 0 0.001 0 0 0 -0.01 0", [PartError::PointsColinear]],
        'type 4, angle too small 2, 3, 4' => ["4 16 0 -0.01 0 -0.001 0 0 0 15 0 0.001 0 0", [PartError::PointsColinear]],
        'type 4, angle too small 3, 4, 1' => ["4 16 0.001 0 0 0 -0.01 0 -0.001 0 0 0 15 0", [PartError::PointsColinear]],
        'type 4, angle too small 4, 1, 2' => ["4 16 0 15 0 0.001 0 0 0 -0.01 0 -0.001 0 0", [PartError::PointsColinear]],
        'type 4, not coplanar 13' => ["4 16 1 1 0 1 -1 0 -1 -1 0 -1 1 1", [PartError::QuadNotCoplanar]],
        'type 4, not coplanar 24' => ["4 16 1 1 0 1 -1 0 -1 -1 1 -1 1 0", [PartError::QuadNotCoplanar]],
        'type 4, bowtie 1324' => ["4 16 -1 -1 0 1 1 0 -1 1 0 1 -1 0", [PartError::QuadNotConvex]],
        'type 4, bowtie 1243' => ["4 16 -1 -1 0 -1 1 0 1 -1 0 1 1 0", [PartError::QuadNotConvex]],
        'type 4, concave 13' => ["4 16 1 0 0 0 1 0 0.5 0 0 0 -1 0", [PartError::QuadNotConvex]],
        'type 4, concave 24' => ["4 16 1 0 0 0 1 0 -1 0 0 0 0.5 0", [PartError::QuadNotConvex]],
        'type 5, identical line points' => ["5 24 0 1 0 0 1 0 1 1 0 0 1 1", [PartError::IdenticalPoints]],
        'type 5, identical control points' => ["5 24 0 1 0 0 -1 0 0 1 1 0 1 1", [PartError::IdenticalPoints]],
        'five decimal places' => ["3 16 0.12345 0 0 0 1 0 -1 0 0", true],
        'six decimal places' => ["3 16 0.123456 0 0 0 1 0 -1 0 0", [PartError::DecimalPrecision]],
        'five decimal places before six' => ["3 16 0.12345 0.123456 0 0 1 0 -1 0 0", [PartError::DecimalPrecision]],
        'single zero after point' => ["3 16 1.0 0 0 0 1 0 -1 0 0", true],
        'two zeros after point' => ["3 16 1.00 0 0 0 1 0 -1 0 0", [PartError::TrailingZeros]],
        'trailing zero after digit' => ["3 16 1.10 0 0 0 1 0 -1 0 0", [PartError::TrailingZeros]],
        'trailing zero on last coordinate' => ["3 16 1 0 0 0 1 0 1 0 0.50", [PartError::TrailingZeros]],
        'leading zero mid line' => ["3 16 01 0 0 0 1 0 1 0 1", [PartError::LeadingZeros]],
        'leading zero on last coordinate' => ["3 16 1 0 0 0 1 0 1 0 01", [PartError::LeadingZeros]],
    ]);

    test('check NoOverlappingPolygons', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n\n{$input}";
        expect($text)->toHaveCheckResult($expected, 'NoOverlappingPolygons');
    })->with([
        'duplicate quad' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 1 0 0 1 1 0 0 1 0 0 0 0", [PartError::OverlappingPolygons]],
        'partial overlap' => ["4 16 0 0 0 2 0 0 2 2 0 0 2 0\n3 16 1 1 0 3 1 0 3 3 0", [PartError::OverlappingPolygons]],
        'different colours' => ["4 16 0 0 0 4 0 0 4 4 0 0 4 0\n4 4 1 1 0 2 1 0 2 2 0 1 2 0", [PartError::OverlappingPolygons]],
        'slanted plane' => ["4 16 0 0 0 2 0 2 2 2 2 0 2 0\n3 16 1 1 1 3 1 3 3 3 3", [PartError::OverlappingPolygons]],
        'shared edge' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 1 0 0 2 0 0 2 1 0 1 1 0", true],
        'shared corner with meeting bounds' => ["3 16 0 0 0 2 0 0 0 2 0\n3 16 2 2 0 0 2 0 2 0 0", true],
        'overlap from rounding' => ["4 16 0 0 0 1.005 0 0 1.005 1 0 0 1 0\n4 16 1 0 0 2 0 0 2 1 0 1 1 0", true],
        'parallel planes' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 0 0 0.01 1 0 0.01 1 1 0.01 0 1 0.01", true],
        'crossing planes' => ["4 16 0 0 0 2 0 0 2 2 0 0 2 0\n4 16 1 0 -1 1 0 1 1 2 1 1 2 -1", true],
        'back to back' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 0 1 0 1 1 0 1 0 0 0 0 0", [PartError::OverlappingPolygons]],
        'back to back, different colours' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 4 0 1 0 1 1 0 1 0 0 0 0 0", [PartError::OverlappingPolygons]],
        'texmap geometry and its fallback' => ["0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !: 4 16 0 0 0 1 0 0 1 1 0 0 1 0\n0 !TEXMAP FALLBACK\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n0 !TEXMAP END", true],
        'within a texmap fallback' => ["0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !TEXMAP FALLBACK\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n0 !TEXMAP END", [PartError::OverlappingPolygons]],
        'texmap geometry and the rest of the part' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !: 4 16 0 0 0 1 0 0 1 1 0 0 1 0\n0 !TEXMAP END", [PartError::OverlappingPolygons]],
        'invalid polygons' => ["4 16 0 0 0 1 1 0 1 0 0 0 1 0\n4 16 0 0 0 1 0 0 1 1 0 0 1 0\n3 16 0 0 0 0 0 0 1 1 0", true],
    ]);

    test('check NoIdenticalLines', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n\n{$input}";
        expect($text)->toHaveCheckResult($expected, 'NoIdenticalLines');
    })->with([
        'type 2, reversed' => ["2 24 0 0 0 1 0 0\n2 24 1 0 0 0 0 0", [PartError::IdenticalLines]],
        'type 2, one point different' => ["2 24 0 0 0 1 0 0\n2 24 0 0 0 1 0 1", true],
        'type 3, reordered' => ["3 16 0 0 0 1 0 0 0 1 0\n3 16 0 1 0 1 0 0 0 0 0", [PartError::IdenticalLines]],
        'type 3, one point different' => ["3 16 0 0 0 1 0 0 0 1 0\n3 16 0 0 0 1 0 0 0 2 0", true],
        'type 4, reordered' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 1 1 0 0 1 0 0 0 0 1 0 0", [PartError::IdenticalLines]],
        'type 4, different points' => ["4 16 0 0 0 1 0 0 1 1 0 0 1 0\n4 16 1 0 0 2 0 0 2 1 0 1 1 0", true],
        'type 5, different control points' => ["5 24 0 0 0 1 0 0 0 1 0 0 -1 0\n5 24 1 0 0 0 0 0 0 2 0 0 -2 0", [PartError::IdenticalLines]],
        'type 5, only control points the same' => ["5 24 0 0 0 1 0 0 0 1 0 0 -1 0\n5 24 0 0 0 2 0 0 0 1 0 0 -1 0", true],
        'different types' => ["2 24 0 0 0 1 0 0\n5 24 0 0 0 1 0 0 0 1 0 0 -1 0", true],
        'different colours' => ["3 16 0 0 0 1 0 0 0 1 0\n3 4 0 0 0 1 0 0 0 1 0", [PartError::IdenticalLines]],
        'numbers written differently' => ["2 24 0 0 0 1 0 0.5\n2 24 -0 0 0.0 1.0 0 .5", [PartError::IdenticalLines]],
        'same coordinates on different axes' => ["2 24 0 1 0 1 0 0\n2 24 1 1 0 0 0 0", true],
        'texmap geometry and its fallback' => ["0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !: 3 16 0 0 0 1 0 0 0 1 0\n0 !TEXMAP FALLBACK\n3 16 0 0 0 1 0 0 0 1 0\n0 !TEXMAP END", true],
        'within a texmap fallback' => ["0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !TEXMAP FALLBACK\n3 16 0 0 0 1 0 0 0 1 0\n3 16 0 0 0 1 0 0 0 1 0\n0 !TEXMAP END", [PartError::IdenticalLines]],
        'texmap geometry and the rest of the part' => ["3 16 0 0 0 1 0 0 0 1 0\n0 !TEXMAP START PLANAR 0 0 0 1 0 0 0 1 0 test.png\n0 !: 3 16 0 0 0 1 0 0 0 1 0\n0 !TEXMAP END", [PartError::IdenticalLines]],
    ]);

    it('reports each identical line once with the first line it matches', function () {
        $line = '2 24 0 0 0 1 0 0';
        $result = app(PartChecker::class)->runSingle(
            NoIdenticalLines::class,
            new ParsedPartCollection("0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n\n{$line}\n{$line}\n{$line}"),
        );

        expect($result->map(fn (CheckMessage $message) => [$message->line_number, $message->value, $message->text])->all())->toBe([
            [6, '5', "{$line} (identical to line 5)"],
            [7, '5', "{$line} (identical to line 5)"],
        ]);
    });

    it('reports each overlapping line once with the line it overlaps', function () {
        $quad = '4 16 0 0 0 1 0 0 1 1 0 0 1 0';
        $result = app(PartChecker::class)->runSingle(
            NoOverlappingPolygons::class,
            new ParsedPartCollection("0 Test\n0 Name: 123.dat\n0 BFC CERTIFY CCW\n\n{$quad}\n{$quad}\n{$quad}"),
        );

        expect($result->map(fn (CheckMessage $message) => [$message->line_number, $message->value, $message->text])->all())->toBe([
            [6, '5', "{$quad} (overlaps line 5)"],
            [7, '5', "{$quad} (overlaps line 5)"],
        ]);
    });

    it('reports trailing zeros once per line in a full check run', function () {
        $text = "0 Test\n0 Name: 123.dat\n0 Author: Test User [TestUser]\n0 !LDRAW_ORG Unofficial_Part\n0 !LICENSE Licensed under CC BY 4.0 : see CAreadme.txt\n0 BFC CERTIFY CCW\n0 !CATEGORY Brick\n3 16 1.10 0 0 0 1 0 -1 0 0";
        $result = app(PartChecker::class)->run(new ParsedPartCollection($text));

        expect($result->filter(fn (CheckMessage $message) => $message->check === PartError::TrailingZeros)->pluck('line_number')->all())
            ->toBe([8]);
    });

    test('check NoSelfReference', function (string $input, true|CheckItem|array $expected) {
        $text = "0 Test\n0 Name: test.dat\n0 BFC CERTIFY CCW\n{$input}";
        expect($text)->toHaveCheckResult($expected, 'NoSelfReference');
    })->with([
        'no circular reference, has subparts' => ["1 16 0 0 0 1 0 0 0 1 0 0 0 1 test3.dat\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 test2.dat", true],
        'no circular reference, no subparts' => ["2 1 0 0 0 0 0\n2 2 0 0 0 0 0\n", true],
        'circular reference' => ["1 16 0 0 0 1 0 0 0 1 0 0 0 1 test.dat\n1 16 0 0 0 1 0 0 0 1 0 0 0 1 test2.dat", PartError::CircularReference],
    ]);

    test('check RetiredCategoryWarning', function (string $input, true|CheckItem|array $expected) {
        expect($input)->toHaveCheckResult($expected, 'RetiredCategoryWarning');
    })->with([
        'retired category' => ["0 Minifig Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part", PartWarning::WarningRetiredCategory],
        'active category' => ["0 Brick Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Part", true],
        'retired category, not in parts folder' => ["0 Minifig Test\n0 Name: 123.dat\n0 !LDRAW_ORG Unofficial_Primitive", true],
    ]);

    test('check DescriptionNumberWarning', function (string $input, true|CheckItem|array $expected) {
        expect("0 {$input}\n0 Name: 123.dat")->toHaveCheckResult($expected, 'DescriptionNumberWarning');
    })->with([
        'aligned single digits' => ['Brick  1 x  2', true],
        'unaligned single digits' => ['Brick 1 x 2', PartWarning::WarningDescriptionNumberSpaces],
        'multi digit number' => ['Technic Gear 24 Tooth', true],
        'number after excluded word' => ['Hose Flexible Type 2', true],
        'number before excluded word' => ['Sticker 2 Stripes', true],
    ]);

    test('check PreviewIsValid', function (string $input, true|CheckItem|array $expected) {
        expect("0 Test\n0 Name: 123.dat\n{$input}")->toHaveCheckResult($expected, 'PreviewIsValid');
    })->with([
        'no preview' => ['', true],
        'default preview' => ['0 !PREVIEW 16 0 0 0 1 0 0 0 1 0 0 0 1', true],
        'non-standard rotation' => ['0 !PREVIEW 16 0 0 0 2 0 0 0 1 0 0 0 1', PartWarning::WarningPreviewInvalid],
        'malformed preview' => ['0 !PREVIEW 16 0 0 0 1 0 0 0 0 0 0 1', PartWarning::WarningPreviewInvalid],
    ]);

    test('check NewPartNotPhysicalColor', function (string $input, true|CheckItem|array $expected) {
        expect("0 Test\n0 Name: 123.dat\n{$input}")->toHaveCheckResult($expected, 'NewPartNotPhysicalColor');
    })->with([
        'physical colour part' => ['0 !LDRAW_ORG Unofficial_Part Physical_Colour', PartError::NewPartIsPhysicalColor],
        'obsolete physical colour part' => ["0 !LDRAW_ORG Unofficial_Part Physical_Colour\n0 !CATEGORY Obsolete", true],
        'plain part' => ['0 !LDRAW_ORG Unofficial_Part', true],
    ]);

    test('check UnknownPartNumberReserved', function (string $holder, bool $exists, true|CheckItem|array $expected) {
        UnknownPartNumber::create(['number' => 9001, 'user_id' => User::firstWhere('name', $holder)->id]);
        if ($exists) {
            Part::factory()->unofficial()->create(['filename' => 'parts/u9001.dat']);
        }

        expect("0 Test\n0 Name: u9001.dat\n0 Author: Test User [TestUser]\n0 !LDRAW_ORG Unofficial_Part")
            ->toHaveCheckResult($expected, 'UnknownPartNumberReserved');
    })->with([
        'reserved by someone else' => ['TestUser2', false, PartWarning::WarningUnknownNumberReserved],
        'reserved by the author' => ['TestUser', false, true],
        'replacing an existing part' => ['TestUser2', true, true],
    ]);

    test('check UnknownPartNumberReserved names the number and its holder', function () {
        UnknownPartNumber::create(['number' => 9001, 'user_id' => User::firstWhere('name', 'TestUser2')->id]);
        $part = new ParsedPartCollection("0 Test\n0 Name: u9001.dat\n0 Author: Test User [TestUser]\n0 !LDRAW_ORG Unofficial_Part");

        $messages = app(PartChecker::class)->runSingle(UnknownPartNumberReserved::class, $part);

        expect($messages->first()?->message())->toBe('u9001 is reserved by TestUser2, check with them before using it');
    });

    test('check PatternPartDescription ignores the case of the Colour Combination keyword', function () {
        $text = "0 Brick Test\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part\n0 !KEYWORDS colour combination";

        expect($text)->toHaveCheckResult(true, 'PatternPartDescription');
    });

    it('rejects a submit-only check run on a stored part', function () {
        $part = Part::factory()->unofficial()->createQuietly();

        app(PartChecker::class)->runSingle(ValidBodyMeta::class, $part);
    })->throws(InvalidArgumentException::class);

    it('rejects a stored-part-only check run on submitted text', function () {
        app(PartChecker::class)->runSingle(StickerColorWarning::class, new ParsedPartCollection("0 Test\n0 Name: 123.dat"));
    })->throws(InvalidArgumentException::class);
});

describe('stored part check', function () {
    it('checks the stored part file and keywords', function () {
        $part = Part::factory()->unofficial()->createQuietly([
            'filename' => 'parts/3001p01.dat',
            'description' => 'Brick  2 x  4 with Pattern',
            'type' => PartType::Part,
            'category' => PartCategory::Brick,
            'header' => "0 Brick  2 x  4 with Pattern\n0 Name: 3001p01.dat\n0 !LDRAW_ORG Unofficial_Part",
        ]);

        expect($part)->toHaveCheckResult(PartError::NoSetKeywordForPattern, 'PatternHasSetKeyword');
    });

    it('returns no preview for a stored part without one', function () {
        $part = Part::factory()->unofficial()->createQuietly(['preview' => null]);

        expect((new PartModelAdapter($part))->preview())->toBeNull();
    });

    test('check LibraryLicenseWarning', function (bool $official, License $license, true|CheckItem|array $expected) {
        $factory = $official ? Part::factory()->official() : Part::factory()->unofficial();
        $part = $factory->createQuietly(['license' => $license]);

        expect($part)->toHaveCheckResult($expected, 'LibraryLicenseWarning');
    })->with([
        'unofficial, CC BY 4.0' => [false, License::CC_BY_4, true],
        'unofficial, other license' => [false, License::CC_BY_2, PartWarning::WarningLicense],
        'official, other license' => [true, License::CC_BY_2, true],
    ]);

    test('check StickerColorWarning', function (PartCategory $category, string $colour, true|CheckItem|array $expected) {
        $part = Part::factory()
            ->unofficial()
            ->withBody("1 {$colour} 0 0 0 1 0 0 0 1 0 0 0 1 sticker.dat")
            ->createQuietly([
                'filename' => 'parts/3001d01.dat',
                'type' => PartType::Shortcut,
                'category' => $category,
            ]);

        expect($part)->toHaveCheckResult($expected, 'StickerColorWarning');
    })->with([
        'sticker shortcut, colour 16' => [PartCategory::StickerShortcut, '16', true],
        'sticker shortcut, other colour' => [PartCategory::StickerShortcut, '4', PartWarning::WarningStickerColor],
        'not a sticker shortcut' => [PartCategory::Brick, '4', true],
    ]);

    describe('TrackerHolds', function () {
        it('holds nothing for an official part', function () {
            $part = Part::factory()->official()->createQuietly(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart]);

            expect($part)->toHaveCheckResult(true, 'TrackerHolds');
        });

        it('holds a subpart with no certified parent', function () {
            $part = Part::factory()->unofficial()->createQuietly(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart]);

            expect($part)->toHaveCheckResult([PartAutomatedHold::TrackerNoCertifiedParents], 'TrackerHolds');
        });

        it('does not hold a subpart with a certified parent in the parts folder', function () {
            $part = Part::factory()->unofficial()->createQuietly(['filename' => 'parts/s/3001s01.dat', 'type' => PartType::Subpart]);
            $parent = Part::factory()->unofficial()->createQuietly([
                'filename' => 'parts/3001.dat',
                'type' => PartType::Part,
                'part_status' => PartStatus::Certified,
            ]);
            $parent->subparts()->attach($part->id);

            expect($part)->toHaveCheckResult(true, 'TrackerHolds');
        });

        it('does not hold a helper for missing certified parents', function () {
            $part = Part::factory()->unofficial()->createQuietly(['filename' => 'parts/h/helper.dat', 'type' => PartType::Helper]);

            expect($part)->toHaveCheckResult(true, 'TrackerHolds');
        });

        it('holds a part with an uncertified subfile', function () {
            $part = Part::factory()->unofficial()->createQuietly(['filename' => 'parts/3001.dat', 'type' => PartType::Part]);
            $subpart = Part::factory()->unofficial()->createQuietly([
                'filename' => 'parts/s/3001s01.dat',
                'type' => PartType::Subpart,
                'part_status' => PartStatus::Needs2MoreVotes,
            ]);
            $part->subparts()->attach($subpart->id);

            expect($part)->toHaveCheckResult([PartAutomatedHold::TrackerHasUncertifiedSubfiles], 'TrackerHolds');
        });

        it('holds a part with missing subfiles', function () {
            $part = Part::factory()->unofficial()->createQuietly([
                'filename' => 'parts/3001.dat',
                'type' => PartType::Part,
                'missing_parts' => ['s/3001s01.dat'],
            ]);

            expect($part)->toHaveCheckResult([PartAutomatedHold::TrackerHasMissingSubfiles], 'TrackerHolds');
        });
    });
});
