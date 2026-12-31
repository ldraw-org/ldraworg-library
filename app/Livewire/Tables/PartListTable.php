<?php

namespace App\Livewire\Tables;

use App\Filament\Tables\Constraints\AuthorConstraint;
use App\Filament\Tables\PartTable;
use App\Models\CheckMessage;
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
use Filament\Tables\Filters\BaseFilter;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\QueryBuilder;
use Filament\Tables\Filters\QueryBuilder\Constraints\BooleanConstraint;
use Filament\QueryBuilder\Constraints\Constraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint\Operators\IsAfterOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint\Operators\IsBeforeOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint\Operators\IsDateOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint\Operators\IsMonthOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\DateConstraint\Operators\IsYearOperator;
use Filament\QueryBuilder\Constraints\Operators\Operator;
use Filament\QueryBuilder\Forms\Components\RuleBuilder;
use Filament\Tables\Filters\QueryBuilder\Constraints\RelationshipConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\RelationshipConstraint\Operators\IsRelatedToOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\SelectConstraint\Operators\IsOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint\Operators\ContainsOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint\Operators\EndsWithOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint\Operators\EqualsOperator;
use Filament\Tables\Filters\QueryBuilder\Constraints\TextConstraint\Operators\StartsWithOperator;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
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

        if (isset($this->tableFilters['queryBuilder'])) {
            $this->tableFilters['queryBuilder'] = [
                'rules' => $this->knownRules($this->tableFilters['queryBuilder']['rules'] ?? []),
            ];
        }
    }

    /**
     * Drops the query builder rules from the url that Filament would throw on, e.g. for a constraint since removed.
     *
     * @return array<array-key, array<string, mixed>>
     */
    protected function knownRules(mixed $rules): array
    {
        $constraints = once(fn (): array => array_map(
            fn (Constraint $constraint): string => $constraint->getName(),
            $this->constraints()
        ));

        return collect(is_array($rules) ? $rules : [])
            ->map(fn (mixed $rule): ?array => match (true) {
                !is_array($rule) || !is_array($rule['data'] ?? null) => null,
                ($rule['type'] ?? null) === RuleBuilder::OR_BLOCK_NAME => $this->knownOrGroups($rule),
                in_array($rule['type'] ?? null, $constraints, true) => $rule,
                default => null,
            })
            ->filter()
            ->all();
    }

    /**
     * @param array<string, mixed> $rule
     * @return array<string, mixed>|null
     */
    protected function knownOrGroups(array $rule): ?array
    {
        $groups = $rule['data'][RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME] ?? null;
        $groups = collect(is_array($groups) ? $groups : [])
            ->map(fn (mixed $group): array => ['rules' => $this->knownRules($group['rules'] ?? [])])
            ->filter(fn (array $group): bool => $group['rules'] !== [])
            ->all();

        if ($groups === []) {
            return null;
        }

        $rule['data'][RuleBuilder::OR_BLOCK_GROUPS_REPEATER_NAME] = $groups;

        return $rule;
    }

    /**
     * The url of the list filtered to the parts by the author.
     */
    public static function authorUrl(User $user): string
    {
        return route('parts.list', ['tableFilters' => ['queryBuilder' => ['rules' => [
            'author' => [
                'type' => 'user',
                'data' => ['operator' => 'isRelatedTo', 'settings' => ['value' => [$user->id]]],
            ],
        ]]]]);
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
            ->defaultSort(fn (Builder $query): Builder => filled($this->getTableSearch()) && is_null($this->getTableSortColumn())
                ? $query->orderBySearchRelevance($this->getTableSearch())
                : $query)
            ->recordUrl(fn (Part $p) => route('parts.show', ['part' => $p]));
    }

    /**
     * @return array<BaseFilter>
     */
    protected function filters(): array
    {
        return [
            TernaryFilter::make('library_status')
                ->label('Library Status')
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
                ->constraints($this->constraints()),
        ];
    }

    /**
     * @return array<Constraint>
     */
    protected function constraints(): array
    {
        return [
            TextConstraint::make('description'),
            TextConstraint::make('filename')
                ->label('Part Name')
                ->icon(LibraryIcon::File->value)
                ->pushOperators([
                    $this->withoutPath(ContainsOperator::make()),
                    $this->withoutPath(StartsWithOperator::make()),
                    $this->withoutPath(EndsWithOperator::make()),
                    $this->withoutPath(EqualsOperator::make()),
                ]),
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
            AuthorConstraint::make('hist_user')
                ->label('History Author')
                ->relationship(name: 'history', titleAttribute: 'user_id')
                ->multiple()
                ->pushOperators([$this->negatingRelationship(IsOperator::make())]),
            SelectConstraint::make('type')
                ->label('!LDRAW_ORG Type')
                ->options(PartType::class)
                ->multiple(),
            SelectConstraint::make('type_qualifier')
                ->label('Alias/Physical Colour/Flex Section')
                ->options(PartTypeQualifier::options())
                ->multiple()
                ->pushOperators([$this->withNulls(IsOperator::make())]),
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
                ->multiple()
                ->pushOperators([$this->withNulls(IsOperator::make())]),
            SelectConstraint::make('check_messages')
                ->options(fn (): array => $this->checkOptions())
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
            Constraint::make('dismissed_warnings')
                ->icon(LibraryIcon::BooleanConstraint->value)
                ->operators([
                    Operator::make('dismissed_warnings')
                        ->label(fn (bool $isInverse): string => $isInverse ? 'Has no dismissed warnings' : 'Has dismissed warnings')
                        ->summary('Dismissed warnings')
                        ->query(fn (Builder $query, bool $isInverse): Builder => $isInverse
                            ? $query->whereNot(fn (Builder $q) => $q->hasDismissedWarnings())
                            : $query->hasDismissedWarnings()),
                ]),
            RelationshipConstraint::make('keywords')
                ->selectable(
                    IsRelatedToOperator::make()
                        ->titleAttribute('keyword')
                        ->searchable()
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
                ->multiple()
                ->nullable()
                ->pushOperators([$this->withNulls(IsOperator::make())]),
            SelectConstraint::make('license')
                ->options(License::options())
                ->icon(LibraryIcon::License->value)
                ->multiple(),
            DateConstraint::make('history_date')
                ->relationship(name: 'history', titleAttribute: 'created_at')
                ->pushOperators([
                    $this->negatingRelationship(IsAfterOperator::make()),
                    $this->negatingRelationship(IsBeforeOperator::make()),
                    $this->negatingRelationship(IsDateOperator::make()),
                    $this->negatingRelationship(IsMonthOperator::make()),
                    $this->negatingRelationship(IsYearOperator::make()),
                ]),
            TextConstraint::make('history_comment')
                ->relationship(name: 'history', titleAttribute: 'comment')
                ->pushOperators([
                    $this->negatingRelationship(ContainsOperator::make()),
                    $this->negatingRelationship(StartsWithOperator::make()),
                    $this->negatingRelationship(EndsWithOperator::make()),
                    $this->negatingRelationship(EqualsOperator::make()),
                ]),
            TextConstraint::make('cmdline')
                ->pushOperators([
                    $this->withNulls(ContainsOperator::make()),
                    $this->withNulls(StartsWithOperator::make()),
                    $this->withNulls(EndsWithOperator::make()),
                    $this->withNulls(EqualsOperator::make()),
                ]),
            BooleanConstraint::make('is_pattern'),
            BooleanConstraint::make('is_composite'),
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
        ];
    }

    /**
     * Makes the negated operator also match parts with no value, which SQL comparisons leave out.
     */
    protected function withNulls(Operator $operator): Operator
    {
        return $operator->query(
            fn (Builder $query, string $qualifiedColumn, bool $isInverse, Operator $operator) => $query->where(
                function (Builder $query_inner) use ($qualifiedColumn, $isInverse, $operator): void {
                    $operator->apply($query_inner, $qualifiedColumn);

                    if ($isInverse && $query_inner->getQuery()->wheres !== []) {
                        $query_inner->orWhereNull($qualifiedColumn);
                    }
                }
            )
        );
    }

    /**
     * Makes the negated operator match parts with no related record that matches, instead of parts with any that does not.
     */
    protected function negatingRelationship(Operator $operator): Operator
    {
        return $operator->baseQuery(
            function (Builder $query, bool $isInverse, Operator $operator): Builder {
                $constraint = $operator->getConstraint();
                $relationship = $constraint->getRelationshipName();
                $apply = fn (Builder $related): Builder => (clone $operator)
                    ->inverse(false)
                    ->apply($related, $related->qualifyColumn($constraint->getAttributeForQuery()));

                if ($apply($query->getRelation($relationship)->getModel()->newQuery())->getQuery()->wheres === []) {
                    return $query;
                }

                return $isInverse
                    ? $query->whereDoesntHave($relationship, $apply)
                    : $query->whereHas($relationship, $apply);
            }
        );
    }

    /**
     * Makes the operator compare only the file name, leaving out any folders in the part's filename or the typed text.
     */
    protected function withoutPath(Operator $operator): Operator
    {
        return $operator->query(
            function (Builder $query, Operator $operator): Builder {
                $settings = $operator->getSettings();
                if (is_string($settings['text'] ?? null)) {
                    $settings['text'] = basename(str_replace('\\', '/', $settings['text']));
                }

                $names = Part::query()
                    ->fromSub(
                        Part::select('id')->selectRaw("substring_index(filename, '/', -1) as name"),
                        'names'
                    )
                    ->select('names.id');

                return $query->whereIn(
                    $query->qualifyColumn('id'),
                    (clone $operator)->settings($settings)->apply($names, 'names.name')
                );
            }
        );
    }

    /**
     * The query builder reads its options many times in a request.
     *
     * @return array<string, string>
     */
    protected function checkOptions(): array
    {
        return once(fn (): array => CheckMessage::distinctCheckOptions());
    }
}
