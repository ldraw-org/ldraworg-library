<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Models\AltEdgeOverride;
use App\Services\LDConfig\Enums\AltEdgeRule;
use App\Services\LDConfig\LDConfigFile;
use Closure;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\HtmlString;
use Livewire\Attributes\Computed;

class AltEdgeOverrideManagePage extends BasicResourceManagePage
{
    public string $title = 'LDCfgalt Edge Exceptions';
    protected string $menu = 'admin';

    protected function authorizeAccess(): void
    {
        $this->authorize('manage', AltEdgeOverride::class);
    }

    /**
     * The official LDConfig's colours keyed by code.
     *
     * @return Collection<int, array<string, mixed>>
     */
    #[Computed]
    public function colours(): Collection
    {
        return app(LDConfigFile::class)->entries()
            ->where('meta', 'colour')
            ->keyBy(fn (array $colour): int => (int) $colour['code']);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(AltEdgeOverride::with('user'))
            ->defaultSort('code')
            ->description('Approved edges used in LDCfgalt.ldr in place of the edge its rules give. Every change regenerates LDCfgalt.ldr.')
            ->columns([
                TextColumn::make('code')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('name')
                    ->state(fn (AltEdgeOverride $override): string => $this->colours->get($override->code)['name'] ?? 'Not in LDConfig'),
                TextColumn::make('rule_edge')
                    ->label('Rule edge')
                    ->state(fn (AltEdgeOverride $override): ?string => $this->ruleEdge($override->code))
                    ->formatStateUsing(fn (string $state): HtmlString => $this->swatch($state)),
                TextColumn::make('edge')
                    ->label('Approved edge')
                    ->formatStateUsing(fn (string $state): HtmlString => $this->swatch($state)),
                TextColumn::make('reason')
                    ->wrap(),
                TextColumn::make('user.name')
                    ->label('Approved by')
                    ->placeholder('Imported'),
                TextColumn::make('updated_at')
                    ->label('Approved')
                    ->date()
                    ->sortable(),
                TextColumn::make('status')
                    ->state(fn (AltEdgeOverride $override): string => $this->status($override))
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Current' ? 'success' : 'warning'),
            ])
            ->recordActions([
                EditAction::make()
                    ->label('Edit and approve')
                    ->schema([$this->edgeField(), $this->reasonField()])
                    ->mutateDataUsing(fn (array $data, AltEdgeOverride $record): array => $this->approve($data, $record->code))
                    ->after(fn () => app(LDConfigFile::class)->writeLdcfgalt()),
                DeleteAction::make()
                    ->after(fn () => app(LDConfigFile::class)->writeLdcfgalt()),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label('Add exception')
                    ->schema([
                        TextInput::make('code')
                            ->integer()
                            ->required()
                            ->unique(AltEdgeOverride::class)
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (! $this->colours->has((int) $value)) {
                                    $fail('LDConfig.ldr has no colour with this code.');
                                }
                            }),
                        $this->edgeField(),
                        $this->reasonField(),
                    ])
                    ->mutateDataUsing(fn (array $data): array => $this->approve($data, (int) $data['code']))
                    ->after(fn () => app(LDConfigFile::class)->writeLdcfgalt()),
            ]);
    }

    protected function edgeField(): TextInput
    {
        return TextInput::make('edge')
            ->label('Edge')
            ->placeholder('#RRGGBB')
            ->required()
            ->regex('/^#[0-9A-Fa-f]{6}$/');
    }

    protected function reasonField(): TextInput
    {
        return TextInput::make('reason')
            ->required()
            ->maxLength(255);
    }

    /**
     * Records the editor as approver and the colour's VALUE now, so a later change of VALUE shows the exception as stale.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function approve(array $data, int $code): array
    {
        return [
            ...$data,
            'edge' => strtoupper($data['edge']),
            'value' => $this->colours->get($code)['value'] ?? '',
            'user_id' => Auth::user()->id,
        ];
    }

    protected function ruleEdge(int $code): ?string
    {
        $colour = $this->colours->get($code);

        return is_null($colour) ? null : AltEdgeRule::for($colour)->edge($colour['value'], $colour['edge']);
    }

    protected function status(AltEdgeOverride $override): string
    {
        $colour = $this->colours->get($override->code);

        return match (true) {
            is_null($colour) => 'Stale: colour not in LDConfig',
            strcasecmp($colour['value'], $override->value) !== 0 => "Stale: VALUE now {$colour['value']}, approved for {$override->value}",
            default => 'Current',
        };
    }

    protected function swatch(string $edge): HtmlString
    {
        $edge = e($edge);

        return new HtmlString("<span style=\"display:inline-block;width:1rem;height:1rem;background:{$edge};border:1px solid #888;vertical-align:middle;margin-right:.4rem\"></span>{$edge}");
    }
}
