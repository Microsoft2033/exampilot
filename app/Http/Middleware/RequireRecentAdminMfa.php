<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RequireRecentAdminMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $verifiedAt = $request->session()->get('admin_mfa.verified_at');
        $freshnessWindow = (int) config('admin_security.step_up_seconds', 600);

        $age = is_int($verifiedAt) ? now()->timestamp - $verifiedAt : null;
        if ($age !== null && $age >= 0 && $age <= $freshnessWindow) {
            return $next($request);
        }

        $returnTo = $this->safeReturnPath($request);
        if ($returnTo !== null) {
            $request->session()->put('admin_mfa.step_up_return', $returnTo);
        } else {
            $request->session()->forget('admin_mfa.step_up_return');
        }

        return redirect()->route('admin.security.step-up');
    }

    private function safeReturnPath(Request $request): ?string
    {
        $referer = $request->headers->get('referer');
        if (! is_string($referer) || $referer === '') {
            return null;
        }

        $parts = parse_url($referer);
        if (! is_array($parts)
            || ($parts['scheme'] ?? null) !== $request->getScheme()
            || ($parts['host'] ?? null) !== $request->getHost()
            || (isset($parts['port']) && $parts['port'] !== $request->getPort())) {
            return null;
        }

        $path = $parts['path'] ?? '';
        if (! is_string($path)
            || ! str_starts_with($path, '/admin/')
            || $path === '/admin/security/step-up') {
            return null;
        }

        return $path.(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
