<?php

namespace App\Livewire\Auth;

use App\Livewire\Auth\Traits\ThrottlesAttempts;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;

class Login extends Component implements HasSchemas
{
    use InteractsWithSchemas;
    use ThrottlesAttempts;

    /**
     * Session flash key marking the request that follows a login or logout.
     */
    public const string REDIRECTED_AFTER_AUTH = 'redirected_after_auth';

    public ?array $data = [];

    public function mount(): void
    {
        $this->rememberReferringPage();

        $this->form->fill();
    }

    /**
     * Return to the page the login link was clicked on, unless a protected page sent the visitor here.
     */
    private function rememberReferringPage(): void
    {
        $intended = session('url.intended');
        if ($intended !== null && in_array(session()->previousUrl(), [$intended, route('login')], true)) {
            return;
        }

        $referer = request()->headers->get('referer', '');
        $authPages = [route('login'), route('password.request'), url('/reset-password')];
        if (is_local_url($referer) && !Str::startsWith($referer, $authPages)) {
            redirect()->setIntendedUrl($referer);
        }
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('login')
                    ->label('Username/Email')
                    ->required(),
                TextInput::make('password')
                    ->label('Password')
                    ->password()
                    ->revealable()
                    ->required(),
                Toggle::make('remember')
                    ->label('Remember me')
                    ->default(true)

            ])
            ->statePath('data');
    }

    public function login(): void
    {
        $data = $this->form->getState();

        $accountKey = 'login|' . Str::transliterate(Str::lower($data['login'])) . '|' . request()->ip();
        $limits = [
            $accountKey => 5,
            'login|' . request()->ip() => 20,
        ];

        $this->ensureNotThrottled($limits, 'data.login');

        $field = filter_var($data['login'], FILTER_VALIDATE_EMAIL) ? 'email' : 'name';

        if (!Auth::attempt([$field => $data['login'], 'password' => $data['password']], $data['remember'])) {
            $this->hitThrottles($limits);

            throw ValidationException::withMessages([
                'data.login' => 'Invalid credentials.',
            ]);
        }

        RateLimiter::clear($accountKey);
        session()->regenerate();
        session()->flash(self::REDIRECTED_AFTER_AUTH, true);
        $this->redirectIntended();
    }

    #[Layout('components.layout.base')]
    public function render()
    {
        return view('livewire.auth.login');
    }
}
