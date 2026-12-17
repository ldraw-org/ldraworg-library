<?php

namespace App\Livewire\Auth;

use App\Livewire\Auth\Traits\ThrottlesAttempts;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

class PasswordReset extends Component implements HasSchemas
{
    use InteractsWithSchemas;
    use ThrottlesAttempts;

    public ?array $data = [];

    public string $token = '';

    #[Url]
    public string $email = '';

    public function mount(string $token): void
    {
        $this->token = $token;

        $this->form->fill([
            'email' => $this->email,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('email')
                    ->label('Email')
                    ->email()
                    ->required(),
                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->rule(PasswordRule::defaults())
                    ->confirmed()
                    ->revealable()
                    ->required(),
                TextInput::make('password_confirmation')
                    ->label('Confirm Password')
                    ->password()
                    ->revealable()
                    ->required(),
            ])
            ->statePath('data');
    }

    public function store(): void
    {
        $data = $this->form->getState();
        $data['token'] = $this->token;

        $limits = ['password-reset|' . request()->ip() => 5];
        $this->ensureNotThrottled($limits, 'data.email');

        $status = Password::reset(
            $data,
            function (User $user, string $password): void {
                $user->forceFill(['password' => Hash::make($password)])
                    ->setRememberToken(Str::random(60));
                $user->save();

                event(new PasswordResetEvent($user));
            }
        );

        if ($status !== Password::PASSWORD_RESET) {
            $this->hitThrottles($limits);

            // One message for an unknown email or a bad token, so the form can't confirm which emails have accounts
            throw ValidationException::withMessages([
                'data.email' => __(Password::INVALID_TOKEN),
            ]);
        }

        Notification::make()
            ->title('Password reset successfully.')
            ->success()
            ->send();

        $this->redirectRoute('login');
    }

    #[Layout('components.layout.base')]
    public function render()
    {
        return view('livewire.forms.basic-form', ['submitRoute' => 'store']);
    }
}
