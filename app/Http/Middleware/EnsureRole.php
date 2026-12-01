<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $userRole = $request->user()?->role;
        $roleValue = is_string($userRole) ? $userRole : $userRole?->value;

        if ($roleValue === null || ! in_array($roleValue, $roles, true)) {
            throw new AuthorizationException(__('api.errors.forbidden'));
        }

        return $next($request);
    }
}
