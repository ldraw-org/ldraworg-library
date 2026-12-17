<?php

namespace App\Livewire\Auth\Traits;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Per-minute attempt limits for auth forms.
 *
 * Livewire submits these forms to its own update endpoint, so route throttle
 * middleware never sees them; the components count attempts themselves.
 */
trait ThrottlesAttempts
{
    /**
     * @param array<string, int> $limits throttle key => max attempts per minute
     */
    protected function ensureNotThrottled(array $limits, string $field): void
    {
        foreach ($limits as $key => $maxAttempts) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                $seconds = RateLimiter::availableIn($key);

                throw ValidationException::withMessages([
                    $field => "Too many attempts. Please try again in {$seconds} seconds.",
                ]);
            }
        }
    }

    /**
     * @param array<string, int> $limits throttle key => max attempts per minute
     */
    protected function hitThrottles(array $limits): void
    {
        foreach (array_keys($limits) as $key) {
            RateLimiter::hit($key);
        }
    }
}
