<?php

namespace App\Livewire\Tables;

use App\Filament\Tables\PartTable;
use App\Services\Check\Enums\CheckType;
use Filament\Actions\Action;
use Filament\Support\Enums\Width;
use App\Enums\LibraryIcon;
use App\Enums\License;
use App\Enums\PartCategory;
use App\Enums\PartStatus;
use App\Enums\PartType;
use App\Enums\PartTypeQualifier;
use App\Models\Part\Part;
use App\Models\User;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\QueryBuilder\Constraints\BooleanConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\Constraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\Operators\Operator;
use Filament\Tables\Filters\QueryBuilder\Constraints\RelationshipConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint\Operators\IsOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;

class PartListTable extends BasicTable
{
    /**
     * @var array<string, mixed> | null
     */
    #[Url]
    public ?array $tableFilters = null;

    /**
     * @var ?string
     */
    #[Url(except: '')]
    public $tableSearch = '';

    /**
     * Read the raw search because #[Url] JSON decodes it, e.g. stripping the quotes from a quoted phrase.
     */
    public function mount(): void
    {
        $search = request()->query('tableSearch');
        $this->tableSearch = is_string($search) ? $search : '';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Part::with('votes', 'official_part', 'unofficial_part.votes', 'unofficial_part.official_part'))
            ->columns(PartTable::columns())
            ->recordActions(PartTable::actions())
            ->persistFiltersInSession(false)
            ->persistSearchInSession(false)
            ->filters($this->filters(), layout: FiltersLayout::Modal)
            ->searchable()
            ->filtersTriggerAction(
                fn (Action $action) => $action
                    ->button()
                    ->label('Filters')
                    ->labeledFrom('md')
                    ->slideOver()
            )
            ->filtersFormWidth(Width::FourExtraLarge)
            ->searchUsing(fn (Builder $query, string $search) => $query->searchFull($search))
            ->recordUrl(fn (Part $p) => route('parts.show', ['part' => $p]));
    }

    protected function filters(): array
    {
        return [
            TernaryFilter::make('library_status')
                ->label('Library Status')
                ->nullable()
                ->attribute('part_release_id')
                ->placeholder('All parts')
                ->trueLabel('Official Parts')
                ->falseLabel('Unofficial Parts')
                ->queries(
                    true: fn (Builder $query) => $query->official(),
                    false: fn (Builder $query) => $query->unofficial(),
                    blank: fn (Builder $query) => $query,
                ),
            SelectFilter::make('part_status')
                ->label('Part Status')
                ->multiple()
                ->options(PartStatus::trackerStatusOptions()),
            Filter::make('my_votes')
                ->label('Exclude parts with my vote')
                ->query(fn (Builder $query) => $query->whereDoesntHave('votes', fn (Builder $query2) => $query2->where('user_id', Auth::user()?->id)))
                ->visible(fn () => Auth::check()),
            Filter::make('parent_ready_for_admin')
                ->label('Has a parent ready for admin')
                ->query(fn (Builder $query) => $query->hasAncestorWithStatus([PartStatus::Certified, PartStatus::AwaitingAdminReview]))
                ->visible(fn () => Auth::check()),
            SelectFilter::make('category')
                ->options(PartCategory::class)
                ->searchable()
                ->preload()
                ->multiple(),
            SelectFilter::make('type')
                ->label('!LDRAW_ORG Type')
                ->options(PartType::class)
                ->preload()
                ->multiple(),
            QueryBuilder::make()
                ->constraintPickerColumns(['md' => 2, 'xl' => 3])
                ->constraints([
                    // TODO: Third Party
                    TextConstraint::make('description'),
                    TextConstraint::make('filename')
                        ->label('Part Name')
                        ->icon(LibraryIcon::File->value),
                    RelationshipConstraint::make('user')
                        ->label('Author')
                        ->icon(LibraryIcon::AuthorConstraint->value)
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('author_string')
                                ->preload()
                                ->searchable()
                                ->multiple(),
                        ),
                    SelectConstraint::make('hist_user')
                        ->label('History Author')
                        ->icon(LibraryIcon::AuthorConstraint->value)
                        ->relationship(name: 'history', titleAttribute: 'user_id')
                        ->options(User::whereHas('part_history')->pluck('name', 'id'))
                        ->multiple()
                        ->searchable(),
                    SelectConstraint::make('type')
                        ->label('!LDRAW_ORG Type')
                        ->options(PartType::class)
                        ->multiple(),
                    SelectConstraint::make('type_qualifier')
                        ->label('Alias/Physical Colour/Flex Section')
                        ->options(PartTypeQualifier::options())
                        ->multiple(),
                    RelationshipConstraint::make('release')
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('name')
                                ->multiple(),
                        ),
                    SelectConstraint::make('category')
                        ->options(PartCategory::class)
                        ->searchable()
                        ->icon(LibraryIcon::CategoryConstraint->value)
                        ->multiple(),
                    SelectConstraint::make('check_messages')
                        ->options(
                            fn () =>
                            DB::table('check_messages')
                                ->select(['check_type', 'check'])
                                ->distinct()
                                ->get()
                                ->mapWithKeys(function ($row) {
                                    $check = CheckType::from($row->check_type)->enumClass()::from($row->check);

                                    return [
                                        $check->value => $check->label()
                                    ];
                                })
                        )
                        ->searchable()
                        ->optionsLimit(100)
                        ->icon(LibraryIcon::Error->value)
                        ->multiple()
                        ->operators([
                            IsOperator::make('checks')
                                ->query(function (Builder $query, bool $isInverse, IsOperator $operator) {
                                    $values = $operator->getSettings()['values'] ?? [];

                                    $query->where(function (Builder $query_inner) use ($values, $isInverse) {
                                        foreach ($values as $value) {
                                            // If isInverse is true, we want parts that don't have ANY of these (AND)
                                            // If false, we want parts that have AT LEAST one of these (OR)
                                            if ($isInverse) {
                                                $query_inner->doesntHaveMessage($value);
                                            } else {
                                                $query_inner->orHasMessage($value);
                                            }
                                        }
                                    });
                                })
                        ]),
                    RelationshipConstraint::make('keywords')
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('keyword')
                                ->multiple(),
                        )
                        ->icon(LibraryIcon::KeywordsConstraint->value),
                    SelectConstraint::make('bfc')
                        ->label('BFC Status')
                        ->icon(LibraryIcon::ViewerBfc->value)
                        ->options([
                            'CW' => 'CW',
                            'CCW' => 'CCW',
                        ])
                        ->multiple(),
                    SelectConstraint::make('license')
                        ->options(License::options())
                        ->icon(LibraryIcon::License->value)
                        ->multiple(),
                    DateConstraint::make('history_date')
                        ->relationship(name: 'history', titleAttribute: 'created_at'),
                    TextConstraint::make('history_comment')
                        ->relationship(name: 'history', titleAttribute: 'comment'),
                    TextConstraint::make('cmdline'),
                    BooleanConstraint::make('is_pattern'),
                    BooleanConstraint::make('is_composite'),
                    BooleanConstraint::make('is_dual_mould'),
                    Constraint::make('is_fix')
                        ->label('Is Fix')
                        ->icon(LibraryIcon::BooleanConstraint->value)
                        ->operators([
                            Operator::make('is_fix')
                                ->label(fn (bool $isInverse): string => $isInverse ? 'Not a part fix' : 'Is a part fix')
                                ->summary('Is Fix')
                                ->query(fn (Builder $query, bool $isInverse) => $isInverse
                                    ? $query->unofficial()->whereDoesntHave('official_part')
                                    : $query->whereHas('official_part')),
                        ]),
                    RelationshipConstraint::make('base_part')
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('filename')
                                ->getOptionLabelFromRecordUsing(fn (Part $p) => "{$p->meta_name} - {$p->description}")
                                ->searchable()
                                ->multiple(),
                        )
                        ->icon(LibraryIcon::LegoBrick->value)
                        ->emptyable(),
                    RelationshipConstraint::make('subparts')
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('filename')
                                ->searchable()
                                ->getOptionLabelFromRecordUsing(fn (Part $p) => "{$p->meta_name} - {$p->description}")
                                ->multiple(),
                        )
                        ->icon(LibraryIcon::LegoBrick->value)
                        ->emptyable(),
                    RelationshipConstraint::make('parents')
                        ->selectable(
                            IsRelatedToOperator::make()
                                ->titleAttribute('filename')
                                ->searchable()
                                ->getOptionLabelFromRecordUsing(fn (Part $p) => "{$p->meta_name} - {$p->description}")
                                ->multiple(),
                        )
                        ->icon(LibraryIcon::LegoBrick->value)
                        ->emptyable(),
                ]),
        ];
    }
}
