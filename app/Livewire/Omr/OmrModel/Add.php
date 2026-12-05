<?php

namespace App\Livewire\Omr\OmrModel;

use App\Filament\Forms\Components\AuthorSelect;
use App\Filament\Forms\Components\SetSelect;
use App\Filament\Traits\HasOmrModelFormFields;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Models\User;
use App\Services\LDraw\LDrawModelMaker;
use App\Services\Omr\OmrModel\CompliantFileMaker;
use App\Services\Omr\OmrModel\Creator;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Components\Utilities\Set as SchemaSet;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

class Add extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RestrictsFileUploadsToSchemaComponents;
    use HasOmrModelFormFields;

    public ?array $data = [];

    public function mount(): void
    {
        $this->authorize('create', OmrModel::class);
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->modelFileField()
                    ->afterStateUpdated(fn (mixed $state, SchemaSet $set) => $this->fillMainModelHeader($state, $set)),
                $this->modelChecksView(),
                AuthorSelect::make()
                    ->required(),
                SetSelect::make()
                    ->required()
                    ->live(),
                ...$this->modelDetailFields(),
                Textarea::make('keywords')
                    ->helperText('Keywords of the main model, separated by commas or new lines')
                    ->extraAttributes(['class' => 'font-mono'])
                    ->nullable()
                    ->string()
                    ->rows(3),
                Repeater::make('history')
                    ->helperText('History of the main model')
                    ->table([
                        TableColumn::make('Date')
                            ->width('18%'),
                        TableColumn::make('Author')
                            ->width('30%'),
                        TableColumn::make('Comment'),
                    ])
                    ->schema([
                        DatePicker::make('date')
                            ->displayFormat('Y-m-d')
                            ->required(),
                        TextInput::make('author')
                            ->placeholder('[username] or {Real Name}')
                            ->required()
                            ->regex('~^(?:\[[a-zA-Z0-9_.-]+\]|\{[^}]+\})$~'),
                        TextInput::make('comment')
                            ->required()
                            ->string(),
                    ])
                    ->extraAttributes(['class' => 'font-mono'])
                    ->compact()
                    ->reorderable(false)
                    ->defaultItems(0),
            ])
            ->statePath('data');
    }

    public function preview(LDrawModelMaker $maker): void
    {
        $file = $this->uploadedFile($this->data['modelfile'] ?? null);
        if (is_null($file) || ($this->checks['errors'] ?? []) !== []) {
            return;
        }

        $this->dispatch('open-modal', id: 'ldbi');
        $this->dispatch(
            'ldbi-render-model',
            modelType: 'user',
            mainModelName: 'model.ldr',
            parts: $maker->webGl($file->get()),
            force: true,
        );
    }

    public function create(Creator $creator): void
    {
        $this->authorize('create', OmrModel::class);
        $data = $this->form->getState();

        /** @var TemporaryUploadedFile $file */
        $file = $data['modelfile'];
        $set = Set::findOrFail($data['set_id']);
        $model = $creator->create($file->get(), $file->getClientOriginalName(), $set, User::findOrFail($data['user_id']), $data);

        Notification::make()
            ->title("Added {$model->filename()} to {$set->number} - {$set->name}")
            ->actions([
                Action::make('view')
                    ->url(route('omr.sets.show', $set)),
            ])
            ->success()
            ->send();

        $this->checks = [];
        $this->form->fill();
    }

    /**
     * Fills the keywords and history from the main model of a file without errors.
     */
    protected function fillMainModelHeader(mixed $state, SchemaSet $set): void
    {
        $file = $this->uploadedFile($state);
        if (is_null($file) || ($this->checks['errors'] ?? []) !== []) {
            return;
        }

        $header = app(CompliantFileMaker::class)->mainModelHeader($file->get(), $file->getClientOriginalName());
        $set('keywords', implode(', ', $header['keywords']));
        $set('history', $header['history']);
    }

    #[Layout('components.layout.omr')]
    public function render(): View
    {
        return view('livewire.omr.omr-model.add');
    }
}
