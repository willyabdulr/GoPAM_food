<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireAdminPermission
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user()?->hasAdminPermission($permission), 403, 'Akun admin tidak memiliki izin untuk halaman ini.');

        return $next($request);
    }
}
