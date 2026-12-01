<?php

namespace App\Livewire\Tracker;

use App\Services\Check\CheckMessage;
use App\Services\Check\CheckMessageCollection;
use App\Services\Check\PartChecker;
use App\Services\Check\PartFixer;
use App\Services\LDraw\LDrawFile;
use App\Services\Parser\ParsedPartCollection;
use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Runs the part checks on a single uploaded file without submitting it.
 *
 * @property Schema $form
 */
class PartFileCheck extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    #[Locked]
    public ?string $checkedFilename = null;

    #[Locked]
    public ?CheckMessageCollection $messages = null;

    /** Counted before the messages are capped */
    #[Locked]
    public int $fixableCount = 0;

    /** Check results for the fixed file, once the user has fixed it */
    #[Locked]
    public ?CheckMessageCollection $fixedMessages = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('partfile')
                    ->label('File')
                    // KB; the largest library file is about 1.9 MB
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->previewable(false)
                    ->live()
                    ->afterStateUpdated(fn (mixed $state) => $this->checkFile($state)),
            ])
            ->statePath('data');
    }

    public function fixErrors(PartFixer $fixer, PartChecker $checker): ?StreamedResponse
    {
        $file = $this->uploadedPartFile();

        if (is_null($file) || $this->fixableCount === 0) {
            return null;
        }

        $fixed = $fixer->fix($file->contents);
        $this->fixedMessages = $checker->run(new ParsedPartCollection($fixed), $file->filename)->capped();

        return response()->streamDownload(
            function () use ($fixed): void {
                echo $fixed;
            },
            $file->filename,
            ['Content-Type' => 'text/plain'],
        );
    }

    protected function checkFile(mixed $upload): void
    {
        $this->checkedFilename = null;
        $this->messages = null;
        $this->fixableCount = 0;
        $this->fixedMessages = null;

        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        $file = LDrawFile::fromUploadedFile($upload);

        if ($file->mimetype !== 'text/plain') {
            $this->addError('data.partfile', 'Only LDraw text files can be checked');

            return;
        }

        $this->checkedFilename = $file->filename;
        $messages = app(PartChecker::class)->run(new ParsedPartCollection($file->contents), $file->filename);
        $fixer = app(PartFixer::class);
        $this->fixableCount = $messages->filter(fn (CheckMessage $message): bool => $fixer->isFixable($message))->count();
        $this->messages = $messages->capped();
    }

    protected function uploadedPartFile(): ?LDrawFile
    {
        $upload = $this->form->getState()['partfile'] ?? null;

        if (! $upload instanceof TemporaryUploadedFile) {
            return null;
        }

        $file = LDrawFile::fromUploadedFile($upload);

        return $file->mimetype === 'text/plain' ? $file : null;
    }

    #[Layout('components.layout.tracker')]
    public function render(): View
    {
        return view('livewire.tracker.part-file-check');
    }
}
