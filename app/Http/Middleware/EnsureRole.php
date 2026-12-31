<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Usage: ->middleware('role:manager') or ->middleware('role:admin').
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string $level): Response
    {
        $user = $request->user();

        $allowed = match ($level) {
            'admin' => $user?->isAdmin(),
            'manager' => $user?->isManager(),
            default => false,
        };

        abort_unless($allowed, 403, 'You do not have access to this page.');

        return $next($request);
    }
}
