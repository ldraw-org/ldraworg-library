<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Livewire\Auth\Login;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function logout(Request $request): RedirectResponse
    {
        $redirect = $request->string('redirect')->toString();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash(Login::REDIRECTED_AFTER_AUTH, true);

        return redirect(is_local_url($redirect) ? $redirect : '/');
    }
}
