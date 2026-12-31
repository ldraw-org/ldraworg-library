<?php

namespace App\Livewire\Release;

use Filament\Actions\Contracts\HasActions;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Action;
use App\Enums\PartStatus;
use App\Filament\Tables\Columns\PartStatusColumn;
use App\Models\Part\Part;
use App\Models\Part\PartRelease;
use App\Services\Part\Release\PartReleaseManager;
use App\Services\Part\Release\ReleaseProgress;
use Filament\Notifications\Notification;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\FontWeight;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\Layout\Stack;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Create extends Component implements HasSchemas, HasTable, HasActions
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use InteractsWithTable;

    public function mount(): void
    {
        $this->authorize('create', PartRelease::class);
    }

    /**
     * Checks again on every update, so a page left open stops working once the permission is taken away.
     */
    public function hydrate(): void
    {
        $this->authorize('create', PartRelease::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Part::unofficial()
                ->where('part_status', PartStatus::Certified)
                ->orderBy('type')
                ->orderBy('filename')
            )
            ->columns([
                Split::make([
                    ToggleColumn::make('marked_for_release')
                        ->grow(false),
                    ToggleColumn::make('release_highlight')
                        ->disabled(
                            fn (Part $part) =>
                            !$part->marked_for_release ||
                            !$part->type->inPartsFolder() ||
                            $part->category->isInactive() ||
                            $part->category->isSticker()
                        )
                        ->grow(false),
                    SpatieMediaLibraryImageColumn::make('image')
                        ->collection('image')
                        ->conversion('thumb')
                        ->grow(false)
                        ->extraImgAttributes(['class' => 'object-scale-down w-[35px] max-h-[75px]']),
                    Stack::make([
                        TextColumn::make('filename')
                            ->weight(FontWeight::Bold)
                            ->sortable(),
                        TextColumn::make('description')
                            ->sortable(),
                    ])->alignment(Alignment::Start),
                    Stack::make([
                        PartStatusColumn::make('part_status')
                            ->grow(false)
                            ->label('Status'),
                        TextColumn::make('part_check')
                            ->state(fn (Part $part) => $part->check_messages->withoutDismissed()->unique('check')->map->message())
                            ->listWithLineBreaks()
                            ->alignment(Alignment::End),
                    ])->alignment(Alignment::End),
                ])->from('md')
            ])
            ->recordClasses(function (Part $p) {
                if ($p->check_messages->hasHoldableIssues() || $p->manual_hold_flag === true) {
                    return '!bg-red-300';
                } elseif ($p->check_messages->withoutDismissed()->hasWarnings()) {
                    return '!bg-orange-300';
                }
                return null;
            })
            ->recordActions([
                Action::make('view')
                    ->url(fn (Part $p) => route('parts.show', $p))
                    ->button()
            ])
            ->headerActions([
                Action::make('create-release')
                    ->schema([
                        Toggle::make('include-ldconfig'),
                        FileUpload::make('additional-files')
                    ])
                    ->action(fn (array $data) => $this->createRelease($data))
                    ->visible(fn (): bool => !app(ReleaseProgress::class)->isLockedOut()),
                Action::make('reset-marked-parts')
                    ->action(function () {
                        Part::unofficial()->where('marked_for_release', true)->update([
                            'marked_for_release' => false,
                            'release_highlight' => false,
                        ]);
                        Part::unofficial()
                            ->where('can_release', true)
                            ->where('part_status', PartStatus::Certified)
                            ->update([
                                'marked_for_release' => true
                            ]);
                    })
                    ->visible(fn (): bool => !app(ReleaseProgress::class)->isLockedOut()),
            ]);
    }

    protected function createRelease(array $data): void
    {
        $this->authorize('create', PartRelease::class);
        $addFiles = [];
        if (!is_null($data['additional-files'])) {
            foreach ($data['additional-files'] as $afile) {
                $addFiles[$afile->getClientOriginalName()] = $afile->get();
            }
        }
        $run = app(PartReleaseManager::class)->queueRelease(Auth::user(), $data['include-ldconfig'] ?? false, $addFiles);
        if (is_null($run)) {
            Notification::make()
                ->title('Releases are locked out while a release is running or after one has failed')
                ->danger()
                ->send();

            return;
        }
        $this->redirectRoute('tracker.activity');
    }
    #[Layout('components.layout.tracker')]
    public function render()
    {
        return view('livewire.release.create');
    }
}
