<?php

use App\Livewire\Auth\Login;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            if (app()->environment() === 'local') {
                Route::prefix('dev')->name('dev.')->middleware(['web'])->group(base_path('routes/dev.php'));
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'currentlic' => App\Http\Middleware\CurrentLicense::class,
        ]);
        // The container's nginx already sets REMOTE_ADDR to the visitor's address. Reading X-Forwarded-For
        // again would yield the Cloudflare edge address, which many visitors share.
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
        $middleware->throttleApi();
        $middleware->redirectGuestsTo('/login');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // A page that is not available right after logging in or out falls back to home
        $exceptions->render(function (AuthenticationException|HttpExceptionInterface $e, Request $request) {
            $isUnavailable = $e instanceof AuthenticationException || $e->getStatusCode() === 403;
            if ($isUnavailable && $request->hasSession() && $request->session()->get(Login::REDIRECTED_AFTER_AUTH)) {
                return redirect()->route('index');
            }
        });
        if (app()->environment() === 'production') {
            Integration::handles($exceptions);
        }
    })->create();
