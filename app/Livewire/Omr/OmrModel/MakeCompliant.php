<?php

namespace App\Livewire\Omr\OmrModel;

use App\Enums\License;
use App\Enums\LibraryIcon;
use App\Filament\Forms\Components\SetSelect;
use App\Models\Document\Document;
use App\Models\Omr\Set;
use App\Models\User;
use App\Services\LDraw\LDrawFile;
use App\Services\Omr\OmrModel\CompliantFileMaker;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rewrites an uploaded LDraw model to follow the OMR specification and downloads it. Nothing is stored.
 * The form asks only for the set, author and license the file does not give.
 *
 * @property Schema $form
 */
class MakeCompliant extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public bool $fileChecked = false;

    #[Locked]
    public ?int $fileSetId = null;

    #[Locked]
    public ?int $fileUserId = null;

    #[Locked]
    public ?License $fileLicense = null;

    #[Locked]
    public ?string $fileTheme = null;

    /** @var list<string> Embedded parts the library now has as official parts */
    #[Locked]
    public array $officialParts = [];

    /** @var list<string> Embedded parts the Parts Tracker has changed */
    #[Locked]
    public array $changedParts = [];

    /** @var array<string, string> */
    #[Locked]
    public array $removed = [];

    /** @var list<string> */
    #[Locked]
    public array $updated = [];

    #[Locked]
    public ?string $madeFilename = null;

    /** @var array<string, string> */
    #[Locked]
    public array $renamed = [];

    /** @var array<string, string> */
    #[Locked]
    public array $moved = [];

    /** @var list<string> */
    #[Locked]
    public array $embedded = [];

    /** @var list<string> */
    #[Locked]
    public array $warnings = [];

    public function mount(): void
    {
        $this->form->fill(['embed_unofficial' => true]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('modelfile')
                    ->label('Model File')
                    ->helperText('An LDR or MPD file')
                    ->required()
                    // KB
                    ->maxSize(10240)
                    ->storeFiles(false)
                    ->previewable(false)
                    ->live()
                    ->afterStateUpdated(fn (mixed $state) => $this->checkFile($state)),
                SetSelect::make(useApi: false)
                    ->helperText('The set could not be found from the file name. Use + to add a set that is not listed.')
                    ->required()
                    ->visible(fn (): bool => $this->fileChecked && is_null($this->fileSetId)),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('author_name')
                            ->label('Author Real Name')
                            ->required(),
                        TextInput::make('author_username')
                            ->label('Author Username')
                            ->helperText('The LDraw.org forum username')
                            ->required()
                            ->regex('~^[A-Za-z0-9_.-]+$~'),
                    ])
                    ->visible(fn (): bool => $this->fileChecked && is_null($this->fileUserId)),
                Select::make('license')
                    ->options(License::options(CompliantFileMaker::LICENSES))
                    ->helperText('The file is not under a license OMR models may have')
                    ->required()
                    ->visible(fn (): bool => $this->fileChecked && is_null($this->fileLicense)),
                TextInput::make('sub_model_name')
                    ->label('Sub Model Name')
                    ->helperText('For alternate models, e.g. from the back of a Creator box')
                    ->visible(fn (): bool => $this->fileChecked),
                Toggle::make('remove_official')
                    ->label('Replace embedded parts that are now official')
                    ->helperText(fn (): string => 'Removes ' . implode(', ', $this->officialParts) . ' from the MPD and uses the official parts instead.')
                    ->hint('The official parts may differ and break the model')
                    ->hintIcon(LibraryIcon::Alert->value)
                    ->hintColor('danger')
                    ->visible(fn (): bool => $this->officialParts !== []),
                Toggle::make('update_unofficial')
                    ->label('Update embedded parts the Parts Tracker has changed')
                    ->helperText(fn (): string => 'Replaces ' . implode(', ', $this->changedParts) . ' with the Parts Tracker version.')
                    ->hint('The changed parts may break the model')
                    ->hintIcon(LibraryIcon::Alert->value)
                    ->hintColor('danger')
                    ->visible(fn (): bool => $this->changedParts !== []),
                Toggle::make('embed_unofficial')
                    ->label('Include unofficial parts from the Parts Tracker')
                    ->helperText('Unofficial parts must be included in the MPD. Parts the file already includes are kept.')
                    ->visible(fn (): bool => $this->fileChecked),
            ])
            ->statePath('data');
    }

    /**
     * Makes the file compliant and downloads it, keeping the report of what changed.
     */
    public function make(CompliantFileMaker $maker): ?StreamedResponse
    {
        $data = $this->form->getState();
        $file = $this->uploadedFile($data['modelfile'] ?? null);

        if (is_null($file)) {
            return null;
        }

        $result = $maker->make($file->contents, $file->filename, [
            'set' => Set::findOrFail($this->fileSetId ?? $data['set_id']),
            'sub_model_name' => $data['sub_model_name'] ?? null,
            'theme' => $this->fileTheme,
            'author' => $this->authorString($data),
            'license' => $this->fileLicense ?? License::from($data['license']),
            'embed_unofficial' => (bool) ($data['embed_unofficial'] ?? false),
            'remove_official' => (bool) ($data['remove_official'] ?? false),
            'update_unofficial' => (bool) ($data['update_unofficial'] ?? false),
        ]);
        $this->removed = $result['removed'];
        $this->updated = $result['updated'];
        $this->madeFilename = $result['filename'];
        $this->renamed = $result['renamed'];
        $this->moved = $result['moved'];
        $this->embedded = $result['embedded'];
        $this->warnings = $result['warnings'];

        return response()->streamDownload(
            function () use ($result): void {
                echo $result['contents'];
            },
            $result['filename'],
            ['Content-Type' => 'text/plain'],
        );
    }

    /**
     * The set, author and license the file gives, for the summary.
     *
     * @return array{set: ?string, author: ?string, license: ?string}
     */
    public function fromFile(): array
    {
        return [
            'set' => ($set = Set::find($this->fileSetId)) ? SetSelect::label($set) : null,
            'author' => User::find($this->fileUserId)?->author_string,
            'license' => $this->fileLicense?->label(),
        ];
    }

    /**
     * The file's author when they are a library user, else the typed author, which is the library
     * user with that username if there is one.
     *
     * @param array<string, mixed> $data
     */
    protected function authorString(array $data): string
    {
        $user = User::find($this->fileUserId) ?? User::firstWhere('name', $data['author_username']);

        return $user?->author_string ?? "{$data['author_name']} [{$data['author_username']}]";
    }

    protected function checkFile(mixed $state): void
    {
        $this->fileChecked = false;
        $this->fileSetId = null;
        $this->fileUserId = null;
        $this->fileLicense = null;
        $this->fileTheme = null;
        $this->officialParts = [];
        $this->changedParts = [];
        $this->removed = [];
        $this->updated = [];
        $this->madeFilename = null;
        $this->renamed = [];
        $this->moved = [];
        $this->embedded = [];
        $this->warnings = [];
        // Each file starts from a clean form, so several can be made without reloading the page
        foreach (['set_id', 'author_name', 'author_username', 'license', 'sub_model_name', 'remove_official', 'update_unofficial'] as $field) {
            $this->data[$field] = null;
        }
        $this->data['embed_unofficial'] = true;
        $this->resetErrorBag();

        if (blank($state)) {
            return;
        }

        $file = $this->uploadedFile($state);
        if (is_null($file)) {
            $this->addError('data.modelfile', 'Only LDraw text files can be made compliant');
            return;
        }

        $details = app(CompliantFileMaker::class)->detailsFromFile($file->contents, $file->filename);
        $this->fileChecked = true;
        $this->fileSetId = $details['set']?->id;
        $this->fileUserId = $details['user']?->id;
        $this->fileLicense = $details['license'];
        $this->fileTheme = $details['theme'];
        $this->officialParts = $details['official_parts'];
        $this->changedParts = $details['changed_parts'];

        $user = Auth::user();
        $this->data['author_name'] = $details['author_name'] ?? $user?->realname;
        $this->data['author_username'] = $details['author_username'] ?? $user?->name;
    }

    protected function uploadedFile(mixed $state): ?LDrawFile
    {
        $upload = collect(Arr::wrap($state))->first();
        if (! $upload instanceof TemporaryUploadedFile) {
            return null;
        }

        $file = LDrawFile::fromUploadedFile($upload);

        return $file->mimetype === 'text/plain' ? $file : null;
    }

    /**
     * The OMR specification in the documentation, if it is published.
     */
    public function specificationUrl(): ?string
    {
        $document = Document::query()
            ->where('slug', 'official-model-repository-omr-specification')
            ->where('published', true)
            ->first();

        return is_null($document) ? null : route('documentation.show', [$document->category, $document]);
    }

    #[Layout('components.layout.omr')]
    public function render(): View
    {
        return view('livewire.omr.omr-model.make-compliant');
    }
}
