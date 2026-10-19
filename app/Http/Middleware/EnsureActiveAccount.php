<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->status !== 'active') {
            $guard = Auth::getDefaultDriver();
            Auth::guard($guard)->logout();
            $request->session()->regenerate();
            $request->session()->regenerateToken();

            return redirect()->route($guard === 'admin' ? 'admin.login' : 'login')->withErrors([
                'email' => 'This account is unavailable. Contact support if you need help.',
            ]);
        }

        return $next($request);
    }
}
