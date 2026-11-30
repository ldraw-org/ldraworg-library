<?php

namespace App\Livewire\Tracker;

use App\Services\Check\CheckMessageCollection;
use App\Services\Check\PartChecker;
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

    protected function checkFile(mixed $upload): void
    {
        $this->checkedFilename = null;
        $this->messages = null;

        if (! $upload instanceof TemporaryUploadedFile) {
            return;
        }

        $file = LDrawFile::fromUploadedFile($upload);

        if ($file->mimetype !== 'text/plain') {
            $this->addError('data.partfile', 'Only LDraw text files can be checked');

            return;
        }

        $this->checkedFilename = $file->filename;
        $this->messages = app(PartChecker::class)->run(new ParsedPartCollection($file->contents), $file->filename);
    }

    #[Layout('components.layout.tracker')]
    public function render(): View
    {
        return view('livewire.tracker.part-file-check');
    }
}
