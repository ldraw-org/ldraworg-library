<?php

namespace App\Livewire\Dashboard\Admin\Pages;

use Filament\Actions\EditAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\CreateAction;
use App\Livewire\Dashboard\BasicResourceManagePage;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;

class RoleManagePage extends BasicResourceManagePage
{
    public string $title = "Manage Roles";
    protected string $menu = 'admin';

    protected function authorizeAccess(): void
    {
        $this->authorize('viewAny', Role::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(Role::query())
            ->defaultSort('name')
            ->paginated(false)
            ->columns([
                TextColumn::make('name'),
                TextColumn::make('users_count')
                    ->counts('users')
                    ->sortable()
            ])
            ->recordActions([
                EditAction::make()
                    ->schema($this->formSchema())
                    ->visible(fn (Role $r): bool => Auth::user()?->can('manage', $r) ?? false),
                DeleteAction::make()
                    ->visible(fn (Role $r): bool => $r->users->isEmpty() && (Auth::user()?->can('manage', $r) ?? false))
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema($this->formSchema())
            ]);
    }

    protected function formSchema(): array
    {
        return [
            TextInput::make('name')
                ->string()
                ->required(),
            CheckboxList::make('permissions')
                ->relationship(titleAttribute: 'name'),
        ];
    }
}
