<?php

namespace App\Livewire\Tables;

use App\Filament\Tables\PartTable;
use App\Services\Vote\VoteManager;
use Filament\Actions\Action;
use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\VoteType;
use App\Models\Part\Part;
use App\Models\Vote;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class StickerShortcutsReadyForAdminTable extends BasicTable
{
    public function table(Table $table): Table
    {
        $uncertifiedParts = Part::whereIn('part_status', [
            PartStatus::AwaitingAdminReview,
            PartStatus::Needs2MoreVotes,
            PartStatus::Needs1MoreVote,
            PartStatus::ErrorsFound,
        ]);

        return $table
            ->query(
                Part::unofficial()
                    ->where(function (Builder $q) {
                        $q->orWhere('category', PartCategory::StickerShortcut)
                            ->orWhereLike('description', 'Minifig Torso with Arms %');
                    })
                    ->whereIn('part_status', [PartStatus::AwaitingAdminReview, PartStatus::Needs2MoreVotes, PartStatus::Needs1MoreVote])
                    ->whereNotIn('id', Part::idsUsing($uncertifiedParts))
            )
            ->defaultSort('created_at', 'asc')
            ->heading('Torso/Sticker Shortcuts For Admin')
            ->columns(PartTable::columns())
            ->recordActions([
                Action::make('Fast Track')
                    ->action(function (Part $p) {
                        $vm = app(VoteManager::class);
                        $vm->castVote($p, Auth::user(), VoteType::AdminFastTrack);
                    })
                    ->button()
                    ->outlined()
                    ->visible(fn (Part $p) => Auth::user()?->can('vote', [Vote::class, $p, VoteType::AdminFastTrack]))

            ])
            ->recordUrl(fn (Part $p): string => route('parts.show', $p))
            ->queryStringIdentifier('stickerShortcutsReadyForAdmin');
    }

}
