<?php

namespace App\Livewire\User;

use App\Enums\License;
use App\Models\User;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Settings extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public User $user;
    public array $data = [];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('realname')
                    ->label('Real Name')
                    ->disabled(),
                TextInput::make('name')
                    ->label('User Name')
                    ->disabled()
                    ->helperText('Contact Admin to change real and user names'),
                Select::make('license')
                    ->options(License::options())
                    ->selectablePlaceholder(false)
                    ->disabled()
                    ->helperText('Only CC-BY-4.0 is currently supported'),
                TextInput::make('email')
                    ->email()
                    ->required(),
                Toggle::make('mail_daily_digest')
                    ->label('Receive daily digest of tracked parts and weekly digest of held parts')
                    ->default(true)
                    ->required(),
                Select::make('timezone')
                    ->label('Timezone')
                    ->searchable()
                    ->selectablePlaceholder(false)
                    ->options(array_combine(timezone_identifiers_list(), timezone_identifiers_list()))
                    ->in(timezone_identifiers_list())
                    ->required(),
                Toggle::make('relative_time')
                    ->label('Show time stamps in relative time')
                    ->default(true)
                    ->required(),
                Select::make('records_per_page')
                    ->label('Default records per page')
                    ->options([10 => '10', 25 => '25', 50 => '50', 100 => '100'])
                    ->default(25)
                    ->selectablePlaceholder(false),
            ])
            ->statePath('data')
            ->model($this->user);
    }

    public function mount(): void
    {
        $this->user = auth()->user();
        $this->form->fill($this->user->attributesToArray());
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $this->user->update($data);
        Notification::make()
            ->title('Settings saved')
            ->success()
            ->send();

    }

    #[Layout('components.layout.base')]
    public function render()
    {
        return view('livewire.forms.basic-form', ['submitRoute' => 'save']);
    }
}
