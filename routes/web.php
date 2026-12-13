<?php

use App\Enums\PartType;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DocumentIndexController;
use App\Http\Controllers\DocumentShowController;
use App\Http\Controllers\Part\LastDayDownloadZipController;
use App\Http\Controllers\Part\LatestPartsController;
use App\Http\Controllers\Part\LatestReleaseController;
use App\Http\Controllers\Part\PartDownloadController;
use App\Http\Controllers\Part\PartUpdateController;
use App\Http\Controllers\Part\WeeklyPartsController;
use App\Http\Controllers\ReviewSummaryController;
use App\Http\Controllers\StickerSheetShowController;
use App\Http\Controllers\SupportFilesController;
use App\Http\Controllers\TrackerHistoryController;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordReset;
use App\Livewire\Dashboard\Admin\Index as AdminIndex;
use App\Livewire\Dashboard\Admin\Pages\DocumentCategoryManagePage;
use App\Livewire\Dashboard\Admin\Pages\DocumentEditPage;
use App\Livewire\Dashboard\Admin\Pages\DocumentManagePage;
use App\Livewire\Dashboard\Admin\Pages\LdconfigEdit;
use App\Livewire\Dashboard\Admin\Pages\LibrarySettingsPage;
use App\Livewire\Dashboard\Admin\Pages\PartKeywordManagePage;
use App\Livewire\Dashboard\Admin\Pages\UnknownPartNumberManagePage;
use App\Livewire\Dashboard\Admin\Pages\PartReleaseManagePage;
use App\Livewire\Dashboard\Admin\Pages\ReviewSummaryManagePage;
use App\Livewire\Dashboard\Admin\Pages\RoleManagePage;
use App\Livewire\Dashboard\Admin\Pages\UserManagePage;
use App\Livewire\Dashboard\User\Index as UserIndex;
use App\Livewire\JoinLdraw;
use App\Livewire\LDrawModelViewer;
use App\Livewire\Omr\OmrModel\Add;
use App\Livewire\Omr\OmrModel\MakeCompliant;
use App\Livewire\Omr\Set\Index;
use App\Livewire\Omr\Set\Show as SetShow;
use App\Livewire\Part\Show;
use App\Livewire\Part\Submit;
use App\Livewire\Part\Weekly;
use App\Livewire\PartEvent\Index as PartEventIndex;
use App\Livewire\PbgGenerator;
use App\Livewire\Tracker\PartFileCheck;
use App\Livewire\Poll\Show as PollShow;
use App\Livewire\Release\Create;
use App\Livewire\Search\Suffix;
use App\Livewire\TorsoShortcutHelper;
use App\Livewire\Tracker\ConfirmCA;
use App\Livewire\User\Settings;
use Illuminate\Support\Facades\Route;
use Laravel\Head\Enums\ImageType;

Route::view('/', 'index')->name('index');

// Rate limited Routes
Route::middleware(['throttle:file'])->group(function () {
    Route::get('/webgl/part/{part}', [SupportFilesController::class, 'webglpart'])->name('webgl.part');
    Route::get('/webgl/omr/{omrmodel}', [SupportFilesController::class, 'webglmodel'])->name('webgl.model');
    Route::get('/categories.txt', [SupportFilesController::class, 'categories'])->name('categories-txt');
    Route::get('/library.csv', [SupportFilesController::class, 'libraryCsv'])->name('library-csv');
    Route::get('/omr.csv', [SupportFilesController::class, 'omrCsv'])->name('omr-csv');
    Route::get('/ptreleases/{output}', [SupportFilesController::class, 'ptreleases'])->name('ptreleases');
    Route::get('/tracker/latest-parts', LatestPartsController::class)->name('part.latest');
    Route::get('/tracker/weekly-parts', WeeklyPartsController::class)->name('part.weekly-api');
    Route::get('/tracker/ldrawunf-last-day.zip', LastDayDownloadZipController::class)->name('tracker.last-day');
    Route::get('/update/latest', LatestReleaseController::class)->name('update.latest');
    Route::get('/library/{library}/{filename}', PartDownloadController::class)
        ->whereIn('library', ['official', 'unofficial'])
        ->where('filename', '(' . implode('|', PartType::folders()) . ')/[a-z0-9_-]+\.(dat|png|zip)')
        ->name('part.download');
});

// Login
Route::middleware(['throttle:login'])->group(function () {
    Route::get('/login', Login::class)->name('login');
    Route::post('/logout', [LoginController::class, 'logout'])->middleware('auth');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', PasswordReset::class)->name('password.reset');
});

// Tools
Route::get('/model-viewer', LDrawModelViewer::class)->name('model-viewer');
Route::get('/pbg', PbgGenerator::class)->name('pbg');

Route::view('/icons', 'icon-demo')->name('icon-demo');

// Temporarily disabled until a new join mechanism is developed
// Route::get('/joinldraw', JoinLdraw::class)->name('joinldraw');

Route::middleware(['ldrawmember'])->group(function () {
    Route::view('/polls', 'poll.index')->can('voteAny', App\Models\Poll\Poll::class)->name('poll.index');
    Route::get('/polls/{poll}', PollShow::class)->can('vote', 'poll')->name('poll.show');
});

// Updates
Route::get('/updates', [PartUpdateController::class, 'index'])->name('part-update.index');
Route::get('/updates/view{release:short}', [PartUpdateController::class, 'view'])->name('part-update.view');

Route::prefix('parts')->name('parts.')->group(function () {
    Route::view('/list', 'part.index')->name('list');
    Route::view('/category-list', 'part.category')->name('category.list');

    // Stickers
    Route::view('/sticker-sheets', 'sticker-sheet.index')->name('sticker-sheet.index');
    Route::get('/sticker-sheets/{sheet}', StickerSheetShowController::class)->name('sticker-sheet.show');

    // Search
    Route::get('/search/suffix', Suffix::class)->name('search.suffix');

    Route::get('/{part}', Show::class)->name('show');

    Route::get('/{filename}', Show::class)
        ->where('filename', '(unofficial/)?(' . implode('|', PartType::folders()) . ')/([a-z0-9_-]+\.(dat|png))')
        ->name('show.file');

});

// Users
Route::view('/users', 'user.index')->name('users.index');

Route::prefix('tracker')->name('tracker.')->group(function () {
    Route::view('/', 'tracker.main')->name('main');

    Route::middleware(['auth', 'currentlic'])->group(function () {
        Route::get('/submit', Submit::class)->name('submit');
        Route::get('/torso-helper', TorsoShortcutHelper::class)->name('torso-helper');
    });

    Route::get('/weekly', Weekly::class)->name('weekly');
    Route::get('/file-check', PartFileCheck::class)->name('file-check');
    Route::get('/history', TrackerHistoryController::class)->name('history');
    Route::get('/summary/{summary}', ReviewSummaryController::class)->name('summary.view');
    Route::middleware(['auth'])->get('/confirmCA', ConfirmCA::class)->name('confirmCA.show');

    Route::get('/activity', PartEventIndex::class)->name('activity');

    Route::view('/next-release', 'part.nextrelease')->name('next-release');

    Route::middleware(['auth'])->get('/release/create', Create::class)->name('release.create');
});

Route::prefix('omr')->name('omr.')->withHead(
    icon: [['href' => asset('/images/LDraw_Black_64x64.png'), 'type' => ImageType::Png]]
)->group(function () {
    Route::view('/', 'omr.main')->name('main');
    Route::get('/sets', Index::class)->name('sets.index');
    Route::get('sets/{set}', SetShow::class)->name('sets.show');
    Route::get('/set/{setnumber}', SetShow::class)->name('show.setnumber');
    Route::get('/make-compliant', MakeCompliant::class)->name('make-compliant');
    Route::middleware(['auth'])->get('/add', Add::class)->name('add');
});


Route::prefix('documentation')->name('documentation.')->withHead(
    icon: [['href' => asset('/images/LDraw_Orange_64x64.png'), 'type' => ImageType::Png]]
)->group(function () {
    Route::get('/', DocumentIndexController::class)->name('index');
    Route::get('/{document_category}/{document}', DocumentShowController::class)->name('show')->scopeBindings();
});

Route::middleware(['auth'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', AdminIndex::class)->name('index');
    Route::get('/users', UserManagePage::class)->name('users.index');
    Route::get('/summaries', ReviewSummaryManagePage::class)->name('summaries.index');
    Route::get('/roles', RoleManagePage::class)->name('roles.index');
    Route::get('/documents', DocumentManagePage::class)->name('documents.index');
    Route::get('/documents/create', DocumentEditPage::class)->name('documents.create');
    Route::get('/documents/{document:id}/edit', DocumentEditPage::class)->name('documents.edit');
    Route::get('/document-categories', DocumentCategoryManagePage::class)->name('document-categories.index');
    Route::get('/part-keywords', PartKeywordManagePage::class)->name('part-keywords.index');
    Route::get('/unknown-part-numbers', UnknownPartNumberManagePage::class)->name('unknown-part-numbers.index');
    Route::get('/part-releases', PartReleaseManagePage::class)->name('part-releases.index');
    Route::get('/settings', LibrarySettingsPage::class)->name('settings.index');
    Route::get('/ldconfig', LdconfigEdit::class)->name('ldconfig.index');
});


Route::middleware(['auth'])->prefix('dashboard')->name('dashboard.')->group(function () {
    Route::get('/', UserIndex::class)->name('index');
    Route::get('/settings', Settings::class)->name('settings');
});

// permanentRedirects
Route::name('permanentRedirects.')->group(function () {
    Route::permanentRedirect('/docs', 'https://www.ldraw.org/docs-main.html')->name('doc');

    Route::permanentRedirect('/official/search', '/parts/list')->name('official.search');
    Route::permanentRedirect('/official/suffixsearch', '/search/suffix')->name('official.suffix');
    Route::permanentRedirect('/official/list', '/parts/list')->name('official.list');
    Route::permanentRedirect('/official/{part:id}', 'parts/{part:id}')->name('official.part.show');
    Route::permanentRedirect('/official/{partfile}', '/parts/{partfile}')->name('official.part.name');

    Route::permanentRedirect('/ptreleases', '/ptreleases/tab')->name('ptreleases');

    Route::permanentRedirect('/search', '/parts/list')->name('search');
    Route::permanentRedirect('/search/part', '/parts/list')->name('search.part');
    Route::permanentRedirect('/search/sticker', '/sticker-sheets')->name('search.sticker');
    Route::permanentRedirect('/search/suffix', '/parts/search/suffix')->name('search.suffix');

    Route::permanentRedirect('/sticker-sheets', '/parts/sticker-sheets')->name('sticker-sheets.index');
    Route::permanentRedirect('/sticker-sheets/{sheet}', '/parts/sticker-sheets/{sheet}')->name('sticker-sheet.show');

    Route::permanentRedirect('/tracker/list', '/parts/list')->name('tracker.list');
    Route::permanentRedirect('/tracker/search', '/parts/list')->name('tracker.search');
    Route::permanentRedirect('/tracker/suffixsearch', '/search/suffix')->name('tracker.suffix');
    Route::permanentRedirect('/tracker/{part:id}', '/parts/{part:id}')->name('tracker.part.show');
    Route::permanentRedirect('/tracker/{partfile}', '/parts/{partfile}')->name('tracker.part.name');
});
