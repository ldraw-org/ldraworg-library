<?php

namespace App\Livewire\Tracker;

use App\Services\Check\CheckMessage;
use App\Services\Check\CheckMessageCollection;
use App\Services\Check\PartChecker;
use App\Services\Check\PartFixer;
use App\Services\LDraw\LDrawFile;
use App\Services\LDraw\PolygonOptimizer;
use App\Services\Parser\ParsedPartCollection;
use Filament\Forms\Components\Checkbox;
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
 * Runs the part checks on a single uploaded file without submitting it, and offers the file back with
 * its fixable errors fixed and, optionally, its polygons optimized afterwards.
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

    /** Check results for the processed file, once the user has downloaded it */
    #[Locked]
    public ?CheckMessageCollection $fixedMessages = null;

    /** What was done to the processed file, e.g. "fixing and optimizing" */
    #[Locked]
    public ?string $processedSteps = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                FileUpload::make('partfile')
                    ->hiddenLabel(true)
                    // KB; the largest library file is about 1.9 MB
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->previewable(false)
                    ->live()
                    ->afterStateUpdated(fn (mixed $state) => $this->checkFile($state)),
                Checkbox::make('optimize')
                    ->label('Optimize polygons')
                    ->helperText(
                        'Merges flat triangles and quads of the same colour into fewer, better-shaped polygons. '
                        . 'Vertices on colour edges or used by other lines are kept, so the shape does not change. '
                        . 'Runs after any fixes.'
                    )
                    ->live(),
            ])
            ->statePath('data');
    }

    /**
     * Whether downloading would change the file: it has fixable errors or optimizing is ticked.
     */
    public function canProcess(): bool
    {
        return ! is_null($this->messages) && ($this->fixableCount > 0 || $this->shouldOptimize());
    }

    /**
     * Fixes the fixable errors, then optimizes the polygons if ticked, and downloads the result.
     */
    public function processFile(PartFixer $fixer, PolygonOptimizer $optimizer, PartChecker $checker): ?StreamedResponse
    {
        $file = $this->uploadedPartFile();

        if (is_null($file) || ! $this->canProcess()) {
            return null;
        }

        $contents = $file->contents;
        $steps = [];

        if ($this->fixableCount > 0) {
            $contents = $fixer->fix($contents);
            $steps[] = 'fixing';
        }

        if ($this->shouldOptimize()) {
            $contents = $optimizer->optimize($contents);
            $steps[] = 'optimizing';
        }

        $this->processedSteps = implode(' and ', $steps);
        $this->fixedMessages = $checker->run(new ParsedPartCollection($contents), $file->filename)->capped();

        return response()->streamDownload(
            function () use ($contents): void {
                echo $contents;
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
        $this->processedSteps = null;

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

    public function shouldOptimize(): bool
    {
        return (bool) ($this->data['optimize'] ?? false);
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
