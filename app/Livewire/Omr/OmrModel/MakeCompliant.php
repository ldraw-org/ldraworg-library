<?php

namespace App\Livewire\Omr\OmrModel;

use App\Models\Document\Document;
use App\Models\Omr\Set;
use App\Services\LDraw\LDrawFile;
use App\Services\Omr\OmrModel\CompliantFileMaker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Set as SchemaSet;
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
 *
 * @property Schema $form
 */
class MakeCompliant extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public ?string $madeFilename = null;

    /** @var array<string, string> */
    #[Locked]
    public array $renamed = [];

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
                    ->helperText('An LDR or MPD file. The set and author are filled in from the file where possible.')
                    ->required()
                    // KB
                    ->maxSize(10240)
                    ->storeFiles(false)
                    ->previewable(false)
                    ->live()
                    ->afterStateUpdated(fn (mixed $state, SchemaSet $set) => $this->fillFromFile($state, $set)),
                Grid::make(['default' => 1, 'md' => 2])
                    ->schema([
                        TextInput::make('set_number')
                            ->label('Set Number')
                            ->helperText('As printed on the box, with a qualifier such as -2 only when an older set has the same number')
                            ->required()
                            ->regex('~^\d+(-\d+)?$~')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (?string $state, SchemaSet $set) => $this->fillFromSet($state, $set)),
                        TextInput::make('set_name')
                            ->label('Set Name')
                            ->helperText('The English name printed on the box')
                            ->required(),
                        TextInput::make('sub_model_name')
                            ->label('Sub Model Name')
                            ->helperText('For alternate models, e.g. from the back of a Creator box'),
                        TextInput::make('theme')
                            ->helperText('The LEGO theme of the set'),
                        TextInput::make('author_name')
                            ->label('Author Name')
                            ->helperText("Replaces the main model's author and fills in files with none")
                            ->required(),
                        TextInput::make('author_username')
                            ->label('Author Username')
                            ->helperText('Your LDraw.org username, if you have one')
                            ->regex('~^[A-Za-z0-9_.-]+$~'),
                    ]),
                Toggle::make('embed_unofficial')
                    ->label('Include unofficial parts from the Parts Tracker')
                    ->helperText('Unofficial parts must be included in the MPD. Parts the file already includes are kept.'),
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

        $result = $maker->make($file->contents, $file->filename, $data);
        $this->madeFilename = $result['filename'];
        $this->renamed = $result['renamed'];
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

    protected function fillFromFile(mixed $state, SchemaSet $set): void
    {
        $this->madeFilename = null;
        $this->renamed = [];
        $this->embedded = [];
        $this->warnings = [];

        if (blank($state)) {
            return;
        }

        $file = $this->uploadedFile($state);
        if (is_null($file)) {
            $this->addError('data.modelfile', 'Only LDraw text files can be made compliant');
            return;
        }

        $details = app(CompliantFileMaker::class)->detailsFromFile($file->contents, $file->filename);
        $user = Auth::user();
        $details['author_name'] ??= $user?->realname;
        $details['author_username'] ??= $user?->name;

        foreach ($details as $field => $value) {
            if (filled($value)) {
                $set($field, $value);
            }
        }
    }

    protected function fillFromSet(?string $number, SchemaSet $set): void
    {
        if (blank($number)) {
            return;
        }

        $number = str_contains($number, '-') ? $number : "{$number}-1";
        $found = Set::firstWhere('number', $number);
        if (! is_null($found)) {
            $set('set_name', $found->name);
            $set('theme', $found->theme?->name);
        }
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
