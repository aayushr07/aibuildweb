<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudioAuthController extends Controller
{
    public function showLogin(Request $request): View|RedirectResponse
    {
        $configuredPassword = (string) config('services.studio.password', '');
        if ($configuredPassword === '' || $request->session()->get('studio_authenticated') === true) {
            return redirect()->route('home');
        }

        return view('studio.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:256'],
        ]);

        $expectedUser = (string) config('services.studio.username', 'admin');
        $expectedPass = (string) config('services.studio.password', '');

        if (
            $expectedPass !== ''
            && hash_equals($expectedUser, (string) $validated['username'])
            && hash_equals($expectedPass, (string) $validated['password'])
        ) {
            $request->session()->regenerate();
            $request->session()->put('studio_authenticated', true);

            return redirect()->intended(route('home'));
        }

        return back()
            ->withInput(['username' => $validated['username']])
            ->withErrors(['password' => 'Invalid admin username or password.']);
    }

    public function logout(Request $request): RedirectResponse
    {
        $request->session()->forget('studio_authenticated');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('studio.login')->with('status', 'Logged out of Admin Studio.');
    }
}
