<?php

namespace App\Livewire\Part;

use App\Enums\ExternalSite;
use App\Enums\VoteType;
use App\Filament\Actions\EditHeaderAction;
use App\Filament\Actions\EditNumberAction;
use App\Filament\Actions\EditPreviewAction;
use App\Jobs\UpdateZip;
use App\Services\Check\Enums\PartWarning;
use App\Services\Part\GenerateHeader;
use App\Services\Part\ImageGenerator;
use App\Services\Part\RebrickableSync;
use App\Services\Part\SyncSubparts;
use App\Services\Part\ToggleManualHold;
use App\Services\Part\Validator;
use App\Services\Vote\VoteManager;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use App\Models\RebrickablePart;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use App\Enums\LibraryIcon;
use App\Models\Part\Part;
use App\Services\Part\Remover;
use App\Models\Vote;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Illuminate\Support\Facades\Auth;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Laravel\Head\Facades\Head;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * @property Schema $form
 */
class Show extends Component implements HasSchemas, HasActions
{
    use InteractsWithSchemas;
    use InteractsWithActions;

    public Part $part;
    public array $data = [];
    public bool $webGlSupported = false;

    public function mount(Part $part, ?string $filename = null)
    {
        if ($part->exists) {
            $this->part = $part;
        } else {
            $this->part = Part::when(
                Str::startsWith($filename, 'unofficial/'),
                fn (Builder $query) => $query->unofficial()
            )
                ->where('filename', Str::chopStart($filename, 'unofficial/'))
                ->orderBy('part_release_id', 'desc')
                ->firstOrFail();
        }
        Head::og(
            title: $this->part->filename,
            description: $this->part->description,
            url: request()->url(),
            image: $this->part->getFirstMediaUrl('image')
        )
        ->twitter(
            title: $this->part->filename,
            description: $this->part->description
        );
        $this->form->fill();
    }

    // Vote form functions

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Comment / Vote')
                    ->schema([
                        Radio::make('vote_type')
                            ->label('')
                            ->default(VoteType::Comment)
                            ->options(function () {
                                $user = Auth::user();
                                $options = [];
                                foreach (VoteType::cases() as $vt) {
                                    if ($user?->can('vote', [Vote::class, $this->part, $vt])) {
                                        $options[$vt->value] = $vt->label();
                                    }
                                }
                                return $options;
                            })
                            ->required()
                            ->markAsRequired(false)
                            ->enum(VoteType::class)
                            ->inline()
                            ->inlineLabel(false)
                            ->live()
                            ->validationAttribute('vote type'),
                        Textarea::make('comment')
                            ->rows(5)
                            ->string()
                            ->nullable()
                            ->markAsRequired(false)
                            ->requiredIf('vote_type', [VoteType::Comment, VoteType::Hold])
                            ->extraAttributes(['class' => 'font-mono'])
                            ->validationMessages([
                                'required_if' => 'A comment is required',
                            ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function postVote(): void
    {
        $data = $this->form->getState();
        $vm = app(VoteManager::class);
        $vm->castVote($this->part, Auth::user(), $data['vote_type'], $data['comment'] ?? null);
        $this->part->refresh();
        $this->form->fill();
    }

    // Warning functions

    public function dismissWarning(PartWarning $warning): void
    {
        $this->setWarningDismissed($warning, true);
    }

    public function restoreWarning(PartWarning $warning): void
    {
        $this->setWarningDismissed($warning, false);
    }

    protected function setWarningDismissed(PartWarning $warning, bool $isDismissed): void
    {
        $this->authorize('dismissWarning', $this->part);
        // Not in the policy, which Super Admins bypass
        abort_unless($warning->isDismissable(), 403);

        $this->part->check_messages()->where('check', $warning)->update(['admin_override' => $isDismissed]);
        $this->part->unsetRelation('check_messages');
    }

    // In line functions
    public function trackPartAction(): Action
    {
        $partIsFollowed = $this->part->notification_users->contains(Auth::user()?->id);
        $color = $partIsFollowed ? 'yellow' : 'gray';
        return $this->buttonAction('trackPart', $color)
            ->tooltip($partIsFollowed ? 'Click to stop following this part' : 'Click to follow this part')
            ->hiddenLabel()
            ->icon($partIsFollowed ? LibraryIcon::Bell : LibraryIcon::BellOff)
            ->action(function () {
                $this->part->notification_users()->toggle(Auth::user()?->id);
                $this->part->refresh();
            })
            ->visible($this->part->isUnofficial() && Auth::check());
    }

    public function flagForDeleteAction(): Action
    {
        $color = $this->part->delete_flag ? 'red' : 'gray';
        return $this->buttonAction('flagForDelete', $color)
            ->tooltip($this->part->delete_flag ? 'Click remove deletion flag' : 'Click to flag for deletion')
            ->hiddenLabel()
            ->icon(LibraryIcon::PartFlag)
            ->action(function () {
                $this->part->delete_flag = !$this->part->delete_flag;
                $this->part->save();
            })
            ->visible(Auth::user()?->can('flag-delete', $this->part) ?? false);
    }

    public function manualHoldAction(): Action
    {
        $color = $this->part->manual_hold_flag ? 'red' : 'gray';
        return $this->buttonAction('manualHold', $color)
            ->tooltip($this->part->manual_hold_flag ? 'Click to remove admin hold' : 'Click to place on admin hold')
            ->label('')
            ->icon(LibraryIcon::Error)
            ->action(function () {
                app(ToggleManualHold::class)->handle($this->part);
                $this->part->refresh();
            })
            ->visible(Auth::user()?->can('flag-manual-hold', $this->part) ?? false);
    }

    public function updateImageAction(): Action
    {
        return $this->buttonAction('updateImage')
            ->action(action: function () {
                app(ImageGenerator::class)->regenerateImage($this->part);
                $this->sendFilamentNotification('Image regenerated');
            })
            ->label('Regenerate part image')
            ->icon(LibraryIcon::ImageRefresh)
            ->visible(Auth::user()?->can('update', $this->part) ?? false);
    }

    protected function editHeaderAction(): EditAction
    {
        return EditHeaderAction::make('editHeader')
            ->color('gray')
            ->outlined()
            ->icon(LibraryIcon::FileDocumentOutline)
            ->record($this->part);
    }

    public function regenerateHeaderAction(): Action
    {
        return $this->buttonAction('regenerateHeader')
            ->action(function () {
                $isHeaderChanged = app(GenerateHeader::class)->updatePartHeader($this->part);
                $this->part->save();
                if ($isHeaderChanged && $this->part->isUnofficial()) {
                    UpdateZip::dispatch($this->part->withoutRelations());
                }
                $this->sendFilamentNotification('Part header regenerated');
            })
            ->icon(LibraryIcon::HeaderRefresh)
            ->visible(Auth::user()?->can('update', $this->part) ?? false);
    }

    public function recheckPartAction(): Action
    {
        return $this->buttonAction('recheckPart')
            ->label('Rerun Error Checks')
            ->icon(LibraryIcon::Refresh)
            ->action(function () {
                app(Validator::class)->checkPart($this->part);
                $this->sendFilamentNotification('Part Error Checked');
            })
            ->visible(Auth::user()?->can('update', $this->part) ?? false);
    }

    public function rescanSubpartsAction(): Action
    {
        return $this->buttonAction('rescanSubparts')
            ->action(function () {
                app(SyncSubparts::class)->loadSubparts($this->part);
                $this->part->refresh();
                $this->sendFilamentNotification('Subparts rescanned');
            })
            ->icon(LibraryIcon::SubpartsRefresh)
            ->label('Rescan subparts')
            ->visible(Auth::user()?->can('update', $this->part) ?? false);
    }

    protected function editNumberAction(): EditAction
    {
        return EditNumberAction::make('editNumber')
            ->color('gray')
            ->record($this->part);
    }

    public function editRebrickableLinksAction(): Action
    {
        return $this->buttonAction('editRebrickableLinks')
            ->fillForm(fn (): array => [
                'manual_ids' => $this->part->rebrickable_parts->where('pivot.is_manual', true)->pluck('id')->all(),
                'preferred_id' => $this->part->rebrickable_part_preferred_manual ? (string) $this->part->rebrickable_part_id : 'auto',
            ])
            ->schema([
                TextEntry::make('download_links')
                    ->label('From the Rebrickable downloads')
                    ->state(fn (): array => $this->part->rebrickable_parts
                        ->where('pivot.is_manual', false)
                        ->map(fn (RebrickablePart $rbPart): string => $this->rebrickablePartLabel($rbPart))
                        ->values()
                        ->all())
                    ->listWithLineBreaks()
                    ->placeholder('None'),
                Select::make('manual_ids')
                    ->label('Linked by hand')
                    ->helperText('Rebrickable parts the downloads do not map to any LDraw part. Search by number or name.')
                    ->multiple()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => RebrickablePart::query()
                        ->where('is_local', false)
                        ->where(fn (Builder $query): Builder => $query->whereNull('ldraw')->orWhereJsonLength('ldraw', 0))
                        ->where(fn (Builder $query): Builder => $query
                            ->whereLike('number', "{$search}%")
                            ->orWhereLike('name', "%{$search}%"))
                        ->orderBy('number')
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => $this->rebrickablePartLabel($rbPart)])
                        ->all())
                    ->getOptionLabelsUsing(fn (array $values): array => RebrickablePart::whereIn('id', $values)
                        ->get()
                        ->mapWithKeys(fn (RebrickablePart $rbPart): array => [$rbPart->id => $this->rebrickablePartLabel($rbPart)])
                        ->all())
                    ->live(),
                Radio::make('preferred_id')
                    ->label('Preferred, used for the keywords')
                    ->options(fn (Get $get): array => ['auto' => 'Automatic'] + RebrickablePart::query()
                        ->whereIn('id', $this->part->rebrickable_parts->where('pivot.is_manual', false)->pluck('id')->concat($get('manual_ids') ?? []))
                        ->orderBy('number')
                        ->get()
                        ->mapWithKeys(fn (RebrickablePart $rbPart): array => [(string) $rbPart->id => $this->rebrickablePartLabel($rbPart)])
                        ->all())
                    ->required(),
            ])
            ->action(function (array $data): void {
                app(RebrickableSync::class)->setManualLinks(
                    $this->part,
                    array_map('intval', $data['manual_ids'] ?? []),
                    $data['preferred_id'] === 'auto' ? null : (int) $data['preferred_id'],
                );
                $this->part->refresh();
                $this->sendFilamentNotification('Rebrickable links updated');
            })
            ->modalHeading('Rebrickable links')
            ->icon(LibraryIcon::LinkOn)
            ->tooltip('Edit the Rebrickable parts linked to this part')
            ->hiddenLabel()
            ->visible(Auth::user()?->can('linkRebrickable', Part::class) ?? false);
    }

    protected function rebrickablePartLabel(RebrickablePart $rbPart): string
    {
        return "{$rbPart->number} - {$rbPart->name}";
    }

    // Top menu actions

    protected function viewPartFixAction(): Action
    {
        if ($this->part->isUnofficial() && $this->part->official_part !== null) {
            $route = route('parts.show', $this->part->official_part);
            $label = 'View official part';
        } elseif ($this->part->isOfficial() && $this->part->unofficial_part !== null) {
            $route = route('parts.show', $this->part->unofficial_part);
            $label = 'View unofficial fix';
        } else {
            $route = '';
            $label = '';
        }
        return $this->buttonAction('viewPartFix')
            ->label($label)
            ->url($route)
            ->icon(LibraryIcon::PartFix)
            ->visible($route !== '');
    }

    protected function downloadAction(): Action
    {
        $route = route('part.download', ['library' => $this->part->libFolder(), 'filename' => $this->part->filename]);
        return $this->buttonAction('download')
            ->url($route)
            ->icon(LibraryIcon::Download);
    }

    protected function downloadZipAction(): Action
    {
        $zipFilename = Str::replaceLast('.dat', '.zip', $this->part->filename);
        $route = route('part.download', ['library' => $this->part->libFolder(), 'filename' => $zipFilename]);
        return $this->buttonAction('download')
            ->url($route)
            ->label('Download zip file')
            ->visible($this->part->type->inPartsFolder())
            ->icon(LibraryIcon::DownloadZip);
    }

    protected function patternPartAction(): Action
    {
        $route = route('parts.search.suffix', ['basepart' => basename(($this->part->base_part?->filename ?? $this->part->filename), '.dat')]);
        return $this->buttonAction('patternPart')
            ->url($route)
            ->visible($this->hasSuffixParts())
            ->label('View patterns/composites/shortcuts');
    }

    protected function stickerSearchAction(): Action
    {
        $sticker_cat_id = 58;
        $route = '';
        if ($this->part->rebrickable_part?->rb_part_category_id === $sticker_cat_id) {
            $route = route('parts.sticker-sheet.show', $this->part->rebrickable_part);
        }
        return $this->buttonAction('stickerSearch')
            ->url($route)
            ->visible($this->part->rebrickable_part?->rb_part_category_id === $sticker_cat_id)
            ->label('View sticker sheet parts');
    }

    public function adminCertifyAllAction(): Action
    {
        return $this->massCertAction('adminCertifyAll', 'allAdmin');
    }

    public function certifyAllAction(): Action
    {
        return $this->massCertAction('certifyAll', 'allCertify');
    }

    public function topMenuActionGroup(): ActionGroup
    {
        return ActionGroup::make([
            $this->viewPartFixAction(),
            $this->downloadAction(),
            $this->downloadZipAction(),
            $this->patternPartAction(),
            $this->stickerSearchAction(),
            $this->certifyAllAction(),
            $this->adminCertifyAllAction(),
        ])
            ->buttonGroup();
    }

    // Admin tools actions

    protected function editPreviewAction(): EditAction
    {
        return EditPreviewAction::make('editPreview')
            ->record($this->part);
    }

    public function deleteAction(): DeleteAction
    {
        return DeleteAction::make('delete')
            ->record($this->part)
            ->using(function (Part $record): bool {
                app(Remover::class)->delete($record, Auth::user());

                return true;
            })
            ->visible(
                $this->part->isUnofficial() &&
                (!is_null($this->part->official_part) || $this->part->parents->count() === 0) &&
                (Auth::user()?->can('delete', $this->part) ?? false)
            )
            ->button()
            ->outlined()
            ->hiddenLabel()
            ->icon(LibraryIcon::Remove)
            ->tooltip('Delete this part')
            ->modalDescription('Are you sure you\'d like to delete this part? This cannot be easily undone.')
            ->successRedirectUrl(route('tracker.activity'))
            ->successNotificationTitle('Part deleted');
    }

    public function externalSiteActionGroup(): ActionGroup
    {
        return ActionGroup::make([
            $this->externalSiteAction(ExternalSite::Rebrickable),
            $this->externalSiteAction(ExternalSite::BrickLink),
            $this->externalSiteAction(ExternalSite::BrickOwl),
            $this->externalSiteAction(ExternalSite::Brickset),
        ])
        ->label('External Sites')
        ->buttonGroup();
    }

    public function partOperationsActionGroup(): ActionGroup
    {
        return ActionGroup::make([
            $this->recheckPartAction(),
            $this->rescanSubpartsAction(),
            $this->updateImageAction(),
            $this->editPreviewAction(),
            $this->regenerateHeaderAction(),
            $this->editHeaderAction(),
            $this->editNumberAction(),
        ])
            ->label('Admin Operations')
            ->buttonGroup();
    }
    // Utility Methods

    protected function hasSuffixParts(): bool
    {
        if ($this->part->suffix_parts->isNotEmpty()) {
            return true;
        }
        if (!is_null($this->part->base_part)) {
            return $this->part->base_part->suffix_parts->isNotEmpty();
        }
        if (!is_null($this->part->official_part) && $this->part->official_part->suffix_parts->isNotEmpty()) {
            return true;
        }
        return false;
    }

    protected function buttonAction(string $name, string $color = 'gray'): Action
    {
        return Action::make($name)
            ->color($color)
            ->outlined();
    }

    protected function externalSiteAction(ExternalSite $site): Action
    {
        $url = $site->url($this->part->getExternalSiteNumber($site));
        return $this->buttonAction("view{$site->name}")
            ->label("View on {$site->name}")
            ->url($url ?? '', shouldOpenInNewTab: true)
            ->visible(!is_null($url));
    }

    protected function massCertAction(string $ability, string $gate): Action
    {
        $user = Auth::user();
        $userCanVote = $user?->can($gate, [Vote::class, $this->part]) ?? false;
        return $this->buttonAction($ability)
            ->action(function () use ($user, $ability) {
                $vm = app(VoteManager::class);
                $vm->{$ability}($this->part, $user);
                $this->part->refresh();
                Notification::make()
                    ->title('Quickvote action complete')
                    ->success()
                    ->send();
            })
            ->visible($this->part->isUnofficial() && $userCanVote);
    }

    protected function sendFilamentNotification(string $message): void
    {
        Notification::make()
            ->title($message)
            ->success()
            ->send();
    }

    #[Layout('components.layout.tracker')]
    public function render()
    {
        return view('livewire.part.show');
    }
}
