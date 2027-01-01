<?php

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordReset;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function attemptLogin(string $login, string $password): Testable
{
    return Livewire::test(Login::class)
        ->set('data.login', $login)
        ->set('data.password', $password)
        ->call('login');
}

it('locks an account out after five failed logins', function () {
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);

    foreach (range(1, 5) as $attempt) {
        attemptLogin($user->name, 'wrong')->assertHasErrors(['data.login']);
    }

    attemptLogin($user->name, 'correct-password')->assertHasErrors(['data.login']);
    expect(Auth::check())->toBeFalse();
});

it('logs in after fewer than five failed logins', function () {
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);

    foreach (range(1, 4) as $attempt) {
        attemptLogin($user->email, 'wrong');
    }

    attemptLogin($user->email, 'correct-password')->assertHasNoErrors();
    expect(Auth::id())->toBe($user->id);
});

it('blocks an address that fails twenty logins across accounts', function () {
    foreach (range(1, 20) as $attempt) {
        attemptLogin("nobody{$attempt}", 'wrong');
    }
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);

    attemptLogin($user->name, 'correct-password')->assertHasErrors(['data.login']);
    expect(Auth::check())->toBeFalse();
});

it('stops sending reset links after five requests from one address', function () {
    Notification::fake();
    $user = User::factory()->create();

    foreach (range(1, 5) as $attempt) {
        Livewire::test(ForgotPassword::class)
            ->set('data.email', "nobody{$attempt}@example.com")
            ->call('store')
            ->assertHasNoErrors();
    }

    Livewire::test(ForgotPassword::class)
        ->set('data.email', $user->email)
        ->call('store')
        ->assertHasErrors(['data.email']);
    Notification::assertNothingSent();
});

function resetPassword(string $token, string $email, string $password): Testable
{
    return Livewire::test(PasswordReset::class, ['token' => $token])
        ->set('data.email', $email)
        ->set('data.password', $password)
        ->set('data.password_confirmation', $password)
        ->call('store');
}

it('rotates the remember token when a password is reset', function () {
    Event::fake([PasswordResetEvent::class]);
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    $token = Password::createToken($user);

    resetPassword($token, $user->email, 'new-password')->assertHasNoErrors();

    $user->refresh();
    expect(Hash::check('new-password', $user->password))->toBeTrue()
        ->and($user->remember_token)->not->toBe('old-remember-token');
    Event::assertDispatched(PasswordResetEvent::class);
});

it('refuses a reset password shorter than eight characters', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);

    resetPassword($token, $user->email, 'short')->assertHasErrors(['data.password']);
});

it('gives the same reset error for an unknown email as for a bad token', function () {
    $user = User::factory()->create();

    $badToken = resetPassword('bad-token', $user->email, 'new-password')->errors()->get('data.email');
    $unknownEmail = resetPassword('bad-token', 'nobody@example.com', 'new-password')->errors()->get('data.email');

    expect($unknownEmail)->toBe($badToken);
});

it('returns to the page the login link was clicked on', function () {
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);
    $page = route('tracker.weekly', ['page' => 2]);

    $this->get($page)
        ->assertSee('href="' . route('login') . '"', false)
        ->assertDontSee(route('login') . '?', false);

    Livewire::withHeaders(['Referer' => $page])
        ->test(Login::class)
        ->set('data.login', $user->name)
        ->set('data.password', 'correct-password')
        ->call('login')
        ->assertRedirect($page);
});

it('returns to the protected page that required login', function () {
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);

    $this->get(route('dashboard.index'))->assertRedirect('/login');

    attemptLogin($user->name, 'correct-password')->assertRedirect(route('dashboard.index'));
});

it('prefers the protected page over the page that linked to it', function () {
    $referer = ['Referer' => route('tracker.main')];

    $this->get(route('dashboard.index'), $referer)->assertRedirect('/login');
    $this->get(route('login'), $referer)->assertOk()->assertSessionHas('url.intended', route('dashboard.index'));
    $this->get(route('login'), $referer)->assertOk()->assertSessionHas('url.intended', route('dashboard.index'));
});

it('replaces an abandoned protected page with the page the login link was clicked on', function () {
    $this->get(route('dashboard.index'))->assertRedirect('/login');
    $this->get(route('tracker.main'))->assertOk();

    $this->get(route('login'), ['Referer' => route('tracker.main')])
        ->assertSessionHas('url.intended', route('tracker.main'));
});

it('does not return to the login or password pages', function (string $referer) {
    $this->get(route('login'), ['Referer' => $referer])->assertOk()->assertSessionMissing('url.intended');
})->with([
    fn () => route('login'),
    fn () => route('password.request'),
    fn () => route('password.reset', ['token' => 'some-token', 'email' => 'user@example.com']),
]);

it('ignores referring pages on other sites', function (string $referer) {
    $user = User::factory()->create(['password' => Hash::make('correct-password')]);

    Livewire::withHeaders(['Referer' => $referer])
        ->test(Login::class)
        ->set('data.login', $user->name)
        ->set('data.password', 'correct-password')
        ->call('login')
        ->assertRedirect('/');
})->with([
    'https://evil.example.com/',
    '//evil.example.com/',
    fn () => url('/') . '.evil.example.com/',
]);

it('falls back to home when the page is forbidden right after login', function () {
    $user = User::factory()->create();
    session()->flash(Login::REDIRECTED_AFTER_AUTH, true);
    session()->save();

    $this->actingAs($user)
        ->get(route('tracker.release.create'))
        ->assertRedirect(route('index'));

    $this->actingAs($user)->get(route('tracker.release.create'))->assertForbidden();
});

it('returns to the current page after logout', function () {
    $user = User::factory()->create();
    $page = route('tracker.weekly', ['page' => 2]);

    $this->actingAs($user)->get($page)->assertSee('<input type="hidden" name="redirect" value="' . e($page) . '">', false);

    $this->actingAs($user)->post(route('logout'), ['redirect' => $page])->assertRedirect($page);
    expect(Auth::check())->toBeFalse();
});

it('ignores logout redirects to other sites', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'), ['redirect' => 'https://evil.example.com/'])
        ->assertRedirect('/');
});

it('falls back to home when the page requires login right after logout', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'), ['redirect' => route('dashboard.index')])
        ->assertRedirect(route('dashboard.index'));

    $this->get(route('dashboard.index'))->assertRedirect(route('index'));
    $this->get(route('dashboard.index'))->assertRedirect('/login');
});
