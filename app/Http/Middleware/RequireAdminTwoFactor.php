<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminTwoFactor
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->role === 'admin' && ! $user->is_active) {
            abort(403, 'Akun admin ini sudah dinonaktifkan.');
        }

        $allowedRoutes = [
            'admin.security.two-factor.challenge',
            'admin.security.two-factor.verify',
            'admin.security.two-factor.setup',
            'admin.security.two-factor.settings',
            'admin.security.two-factor.disable',
        ];

        if ($user?->role === 'admin'
            && $user->admin_two_factor_confirmed_at !== null
            && (int) $request->session()->get('admin_two_factor_verified_for') !== (int) $user->id
            && ! $request->routeIs(...$allowedRoutes)) {
            return redirect()->route('admin.security.two-factor.challenge');
        }

        return $next($request);
    }
}
