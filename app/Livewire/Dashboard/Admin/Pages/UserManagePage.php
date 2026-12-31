<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Utilities\Set;
use App\Enums\License;
use App\Enums\Permission;
use App\Jobs\SyncForumGroups;
use App\Livewire\Dashboard\BasicResourceManagePage;
use App\Livewire\Tables\PartListTable;
use App\Models\User;
use App\Services\External\Discourse;
use App\Services\External\DiscourseRequestFailed;
use App\Services\External\DiscourseUser;
use App\Settings\LibrarySettings;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table as Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class UserManagePage extends BasicResourceManagePage
{
    public string $title = "Manage Users";
    protected string $menu = 'admin';

    /** @var array<string, ?DiscourseUser> forum accounts looked up during this request, keyed by lower-case username */
    protected array $forumAccounts = [];

    protected function authorizeAccess(): void
    {
        $this->authorize('add', User::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(User::query())
            ->defaultSort('realname')
            ->columns([
                TextColumn::make('id')
                    ->sortable(),
                TextColumn::make('realname')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('name')
                    ->sortable()
                    ->searchable(),
                TextColumn::make('email')
                    ->searchable()
                    ->visible(fn (): bool => $this->canViewEmail()),
                TextColumn::make('license.name')
                    ->sortable(),
                TextColumn::make('roles.name')
                    ->wrap(),
                TextColumn::make('parts_count')
                    ->counts('parts')
                    ->sortable()
                    ->url(fn (User $u) => PartListTable::authorUrl($u))
            ])
            ->filters([
                SelectFilter::make('license')
                    ->options(License::options())
                    ->preload()
                    ->multiple(),
                SelectFilter::make('roles')
                    ->relationship('roles', titleAttribute: 'name')
                    ->preload()
                    ->multiple(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema($this->formSchema())
                    ->mutateDataUsing(function (array $data): array {
                        $data['password'] = bcrypt(Str::random(40));
                        return $this->withForumAccount($data, null);
                    })
                    ->after(fn () => SyncForumGroups::dispatch())
                    ->visible(fn () => Auth::user()?->can('add', User::class))
            ])
            ->recordActions([
                EditAction::make()
                    ->schema($this->formSchema())
                    ->mutateRecordDataUsing(fn (array $data): array => $this->canViewEmail() ? $data : Arr::except($data, 'email'))
                    ->mutateDataUsing(fn (array $data, User $record): array => $this->withForumAccount($data, $record))
                    ->after(fn () => SyncForumGroups::dispatch())
                    ->visible(fn (User $u) => Auth::user()?->can('update', $u))
            ]);
    }

    protected function formSchema(): array
    {
        return [
            Select::make('forum_username')
                ->label('Forum Username')
                ->helperText('Search the LDraw.org forum by username or name. Leave blank if they have no forum account.')
                ->searchable()
                ->getSearchResultsUsing(fn (string $search): array => $this->forumSearchResults($search))
                ->getOptionLabelUsing(fn (string $value): string => $value)
                ->live()
                ->afterStateUpdated(fn (?string $state, Set $set, string $operation) => $this->fillFromForumAccount($state, $set, $operation))
                ->rules([fn (?User $record): Closure => $this->forumUsernameRule($record)]),
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            TextInput::make('realname')
                ->required()
                ->maxLength(255),
            TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->visible(fn (string $operation): bool => $operation === 'create' || $this->canViewEmail()),
            Select::make('license')
                ->options(License::options())
                ->default(app(LibrarySettings::class)->default_part_license)
                ->required(),
            Toggle::make('mail_daily_digest')
                ->label('Receive daily digest of tracked parts and weekly digest of held parts')
                ->default(true)
                ->required(),
            Select::make('timezone')
                ->label('Timezone')
                ->options(timezone_identifiers_list())
                ->in(timezone_identifiers_list())
                ->default('UTC')
                ->required(),
            Select::make('roles')
                ->relationship(
                    'roles',
                    titleAttribute: 'name',
                    modifyQueryUsing: fn (Builder $query): Builder => $this->assignableRoles($query),
                )
                ->multiple()
                ->preload()
                ->required(),
            Fieldset::make('Special Account Types')
                ->schema([
                    Checkbox::make('is_legacy')
                        ->label('Legacy User'),
                    Checkbox::make('is_synthetic')
                        ->label('Synthetic User'),
                    Checkbox::make('is_ptadmin')
                        ->label('Parts Tracker Automated User'),
                ])
                ->columns(3),
        ];
    }

    protected function canViewEmail(): bool
    {
        return Auth::user()?->can(Permission::UserViewEmail) ?? false;
    }

    /**
     * Leaves out the Super Admin role unless the current user is a Super Admin.
     */
    protected function assignableRoles(Builder $query): Builder
    {
        return Auth::user()?->hasRole('Super Admin')
            ? $query
            : $query->where('roles.name', '<>', 'Super Admin');
    }

    /**
     * Forum accounts matching the search that are not yet linked to a user, labelled with their name.
     *
     * @return array<string, string> labels keyed by forum username
     */
    protected function forumSearchResults(string $search): array
    {
        if (mb_strlen(trim($search)) < 2) {
            return [];
        }

        try {
            $accounts = app(Discourse::class)->searchUsers(trim($search));
        } catch (DiscourseRequestFailed) {
            return [];
        }

        $linked = User::whereIn('forum_user_id', $accounts->pluck('id'))->pluck('forum_user_id')->all();

        return $accounts
            ->reject(fn (DiscourseUser $account): bool => in_array($account->id, $linked, true))
            ->mapWithKeys(fn (DiscourseUser $account): array => [
                $account->username => is_null($account->name) ? $account->username : "{$account->username} ({$account->name})",
            ])
            ->all();
    }

    /**
     * When adding a user, fills the user name and real name from the forum account picked. Editing a user never
     * changes their names, as they appear in the Author lines of their parts.
     */
    protected function fillFromForumAccount(?string $username, Set $set, string $operation): void
    {
        if ($operation !== 'create' || blank($username)) {
            return;
        }

        try {
            $account = $this->forumAccount($username);
        } catch (DiscourseRequestFailed) {
            return;
        }
        if (is_null($account)) {
            return;
        }

        $set('name', $account->username);
        if (!is_null($account->name)) {
            $set('realname', $account->name);
        }
    }

    /**
     * Fails unless the username names a forum account not already linked to another user.
     */
    protected function forumUsernameRule(?User $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            if (blank($value) || $this->forumUsernameUnchanged($value, $record)) {
                return;
            }

            try {
                $account = $this->forumAccount($value);
            } catch (DiscourseRequestFailed) {
                $fail('The forum could not be reached to check this username. Try again later.');
                return;
            }

            if (is_null($account)) {
                $fail('There is no forum account with this username.');
                return;
            }

            $linkedTo = User::where('forum_user_id', $account->id)
                ->when($record, fn ($query) => $query->whereKeyNot($record->id))
                ->value('name');
            if (!is_null($linkedTo)) {
                $fail("This forum account is already linked to {$linkedTo}.");
            }
        };
    }

    /**
     * Sets the forum account fields from the validated forum username: cleared when blank, kept when unchanged.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    protected function withForumAccount(array $data, ?User $record): array
    {
        $username = $data['forum_username'] ?? null;
        if (blank($username)) {
            return [...$data, 'forum_user_id' => null, 'forum_username' => null, 'forum_last_seen_at' => null];
        }

        if ($this->forumUsernameUnchanged($username, $record)) {
            return [...$data, 'forum_username' => $record->forum_username];
        }

        $account = $this->forumAccount($username);

        return [
            ...$data,
            'forum_user_id' => $account->id,
            'forum_username' => $account->username,
            'forum_last_seen_at' => $account->lastSeenAt,
        ];
    }

    protected function forumUsernameUnchanged(string $username, ?User $record): bool
    {
        return !is_null($record?->forum_user_id) && strcasecmp($record->forum_username ?? '', $username) === 0;
    }

    protected function forumAccount(string $username): ?DiscourseUser
    {
        $key = mb_strtolower($username);
        if (!array_key_exists($key, $this->forumAccounts)) {
            $this->forumAccounts[$key] = app(Discourse::class)->findUser($username);
        }

        return $this->forumAccounts[$key];
    }
}
