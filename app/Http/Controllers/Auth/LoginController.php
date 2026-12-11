<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;

class LoginController extends Controller
{
    private const ACCOUNT_ATTEMPTS = 5;

    private const ACCOUNT_DECAY_SECONDS = 60;

    /**
     * Show the login form.
     */
    public function showLoginForm()
    {
        $response = response()->view('auth.login');

        // Local Vite HMR injects styles and opens a separate WebSocket.
        if (app()->environment('local') && Vite::isRunningHot()) {
            return $response;
        }

        $header = config('app.login_csp_report_only')
            ? 'Content-Security-Policy-Report-Only'
            : 'Content-Security-Policy';

        return $response->header($header, implode('; ', [
            "default-src 'none'",
            "script-src 'self'",
            "style-src 'self' https://fonts.googleapis.com",
            'font-src https://fonts.gstatic.com',
            "img-src 'self'",
            "connect-src 'self'",
            "base-uri 'none'",
            "frame-ancestors 'none'",
            "form-action 'self'",
        ]));
    }

    /**
     * Handle a login request.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['bail', 'required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.string' => 'Masukkan alamat email yang valid.',
            'email.email' => 'Masukkan alamat email yang valid.',
            'email.max' => 'Alamat email maksimal 255 karakter.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.string' => 'Kata sandi harus berupa teks.',
        ]);

        $remember = $request->boolean('remember');

        // Matching addresses share a key even if the database collation ignores case or accents.
        $userId = User::query()->where('email', $credentials['email'])->value('id');
        $key = $userId === null
            ? 'web-login:email:'.hash('sha256', Str::lower($credentials['email']))
            : 'web-login:user:'.$userId;

        try {
            $authenticated = Cache::lock($key.':lock', 15)->block(2, function () use ($key, $credentials, $remember) {
                if (RateLimiter::tooManyAttempts($key, self::ACCOUNT_ATTEMPTS)) {
                    abort(429, '', ['Retry-After' => max(1, RateLimiter::availableIn($key))]);
                }

                $authenticated = Auth::attemptWhen(
                    $credentials,
                    fn (User $user) => $user->is_active && in_array($user->role, [User::ROLE_PEMILIK, User::ROLE_KARYAWAN], true),
                    $remember,
                );

                if ($authenticated) {
                    RateLimiter::clear($key);
                } else {
                    RateLimiter::hit($key, self::ACCOUNT_DECAY_SECONDS);
                }

                return $authenticated;
            });
        } catch (LockTimeoutException) {
            abort(429, '', ['Retry-After' => 2]);
        }

        if ($authenticated) {
            $request->session()->regenerate();

            return redirect()->intended(route(match (Auth::user()->role) {
                User::ROLE_PEMILIK => 'pemilik.dashboard',
                User::ROLE_KARYAWAN => 'karyawan.dashboard',
            }));
        }

        return back()->withErrors([
            'email' => 'Alamat email atau kata sandi yang Anda masukkan salah.',
        ])->onlyInput('email');
    }

    /**
     * Log the user out.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
