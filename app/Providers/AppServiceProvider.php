<?php

namespace App\Providers;

use App\Enums\Permission;
use App\Listeners\PartEventSubscriber;
use App\Models\Omr\Set;
use App\Models\User;
use App\Models\Vote;
use App\Policies\RolePolicy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Event;
use Pan\PanConfiguration;
use Spatie\Permission\Models\Role;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        PanConfiguration::maxAnalytics(200);
    }

    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        Model::preventSilentlyDiscardingAttributes(!$this->app->isProduction());
        // Model::preventLazyLoading(! $this->app->isProduction());

        // Route bindings
        Route::pattern('setnumber', '[a-z0-9]+(-\d+)?');

        Route::bind(
            'setnumber',
            fn (string $value): Set =>
            Set::where(
                fn (Builder $q) =>
                $q->orWhere('number', $value)->orWhere('number', "{$value}-1")
            )
            ->firstOrFail()
        );

        // Rate limiters
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        RateLimiter::for('file', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        Password::defaults(fn () => Password::min(8));


        // Super Admins hold every permission and pass every policy except VotePolicy, whose rules decide which votes a part can take
        // Nobody, Super Admins included, may act on a protected user other than themselves
        Gate::before(function (User $user, string $ability, array $arguments) {
            $target = $arguments[0] ?? null;
            if ($target instanceof User && $target->isNot($user) && $target->isProtected()) {
                return false;
            }

            return $target !== Vote::class && $user->hasRole('Super Admin') ? true : null;
        });

        // Manually register Role policy
        Gate::policy(Role::class, RolePolicy::class);

        Gate::define('viewPulse', function (User $user) {
            return $user->can(Permission::PulseView);
        });

        //Subscriber
        Event::subscribe(PartEventSubscriber::class);
    }
}
