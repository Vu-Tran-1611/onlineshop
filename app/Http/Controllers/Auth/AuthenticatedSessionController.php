<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Providers\RouteServiceProvider;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    /**
     * Display the login view.
     */
    public function create(): View
    {
        $action = 'login';
        return view('frontend.pages.login', ['action' => $action]);
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        $request->session()->regenerate();

        $user = Auth::user();

        // Check if user status is inactive
        if ($user->status === 'inactive') {
            Auth::logout();
            return redirect()->route('login')->withErrors([
                'email' => 'Your account is inactive. Please contact support at ' . config('mail.from.address', 'support@onlineshop.com') . ' for assistance.'
            ]);
        }

        if ($user->role == 'user') {
            return redirect()->intended(RouteServiceProvider::HOME);
        } elseif ($user->role == 'vendor') {
            return redirect()->route("vendor.profile");
        } elseif ($user->role == 'admin') {
            return redirect()->route("admin.profile");
        }

        // Default fallback
        return redirect()->intended(RouteServiceProvider::HOME);
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect('/');
    }
}
