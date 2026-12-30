<?php

namespace App\Livewire\Omr\Set;

use App\Enums\LibraryIcon;
use App\Filament\Traits\HasOmrModelFormFields;
use App\Models\Omr\OmrModel;
use App\Models\Omr\Set;
use App\Services\Omr\OmrModel\CompliantFileMaker;
use App\Services\Omr\OmrModel\ModelFile;
use App\Services\Omr\OmrModel\Updater;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Concerns\RestrictsFileUploadsToSchemaComponents;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Show extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RestrictsFileUploadsToSchemaComponents;
    use HasOmrModelFormFields;

    public Set $set;
    public ?string $model_name = null;
    public ?int $model_id = null;

    public function mount(?Set $set, ?Set $setnumber)
    {
        if (!is_null($set) && $set->exists) {
            $this->set = $set;
        } elseif (!is_null($setnumber) && $setnumber->exists) {
            $this->set = $setnumber;
        } else {
            return response('404');
        }
    }

    public function openModal(int $id): void
    {
        if ($id != $this->model_id) {
            $this->model_name = $this->set->models->find($id)->filename();
            $this->model_id = $id;
        }
        $this->dispatch('open-modal', id: '3d-viewer');
        $this->dispatch('3d-viewer-render-model', modelId: $this->model_id, mainModelName: $this->model_name);
    }

    public function downloadModelAction(): Action
    {
        return Action::make('downloadModel')
            ->label('Download')
            ->color('blue')
            ->record(fn (array $arguments): ?OmrModel => $this->set->models->find($arguments['model'] ?? null))
            ->visible(fn (?OmrModel $record): bool => !is_null($record))
            ->action(fn (OmrModel $record, ModelFile $file, CompliantFileMaker $maker): StreamedResponse => response()->streamDownload(
                function () use ($record, $file): void {
                    echo $file->contents($record);
                },
                $maker->mpdFilename($record->set, $record->alt_model_name),
                ['Content-Type' => 'text/plain'],
            ));
    }

    public function viewModelAction(): Action
    {
        return Action::make('viewModel')
            ->label('3D View')
            ->color('primary')
            ->record(fn (array $arguments): ?OmrModel => $this->set->models->find($arguments['model'] ?? null))
            ->visible(fn (?OmrModel $record): bool => !is_null($record))
            ->action(fn (OmrModel $record) => $this->openModal($record->id));
    }

    public function editModelAction(): Action
    {
        return Action::make('editModel')
            ->label('Edit')
            ->icon(LibraryIcon::FileDocumentOutline)
            ->color('gray')
            ->record(fn (array $arguments): ?OmrModel => $this->set->models->find($arguments['model'] ?? null))
            ->visible(fn (?OmrModel $record): bool => !is_null($record) && (Auth::user()?->can('update', $record) ?? false))
            ->modalHeading(fn (OmrModel $record): string => "Edit {$record->filename()}")
            ->modalSubmitActionLabel('Save')
            ->fillForm(function (OmrModel $record, ModelFile $file): array {
                $this->checks = [];
                $this->fileLicense = $this->storedFileLicense($record);
                $this->authorUnlocked = false;
                $contents = $file->contents($record);

                return [
                    'author_name' => $record->user->realname,
                    'author_username' => $record->user->name,
                    'alt_model' => $record->alt_model,
                    'alt_model_name' => $record->alt_model_name,
                    'missing_parts' => $record->missing_parts,
                    'missing_patterns' => $record->missing_patterns,
                    'missing_stickers' => $record->missing_stickers,
                    'notes' => $record->notes['notes'] ?? null,
                    ...(is_null($contents) ? [] : $this->mainModelHeaderState($contents, $record->filename())),
                ];
            })
            ->schema(fn (OmrModel $record): array => [
                $this->modelFileField($record),
                $this->modelChecksView(),
                ...$this->modelAuthorFields(),
                ...$this->modelDetailFields($record),
                ...$this->modelHeaderFields(),
            ])
            ->action(function (array $data, OmrModel $record, Updater $updater): void {
                $this->authorize('update', $record);

                /** @var ?TemporaryUploadedFile $file */
                $file = $this->uploadedFile($data['modelfile'] ?? null);
                $updater->update($record, $data, $file?->get(), $file?->getClientOriginalName());

                $this->checks = [];
                $this->fileLicense = null;
                $this->model_id = null;
                $this->set->unsetRelation('models');
            })
            ->successNotificationTitle('Model updated');
    }

    #[Layout('components.layout.omr')]
    public function render()
    {
        return view('livewire.omr.set.show');
    }
}
