<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Modules\Company\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        if (Auth::check()) {
            $hasActiveCompany = Auth::user()->companies()
                ->wherePivot('is_active', true)
                ->where('companies.is_active', true)
                ->exists();

            if ($hasActiveCompany) {
                return redirect()->route('dashboard');
            }

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return view('auth.login', [
            'demoCompany' => Company::query()->where('code', 'CRONUS')->first(),
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            return back()
                ->withErrors(['email' => 'Invalid email or password.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        $user = Auth::user();
        $defaultCompany = $user->companies()
            ->wherePivot('is_active', true)
            ->where('companies.is_active', true)
            ->orderByDesc('company_user.is_default')
            ->orderBy('companies.id')
            ->first();

        if (! $defaultCompany) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['email' => 'Your account or assigned company is currently suspended. Contact your administrator.'])
                ->onlyInput('email');
        }

        $request->session()->put('active_company_id', $defaultCompany->id);

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $request->user()->update([
            'password' => Hash::make($validated['password']),
        ]);

        return back()->with('status', 'Your password has been updated.');
    }
}
