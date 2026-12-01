<?php

namespace App\Http\Middleware;

use App\Exceptions\AuthenticationFailedException;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTokenAbility
{
    public function handle(Request $request, Closure $next, string $ability): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if ($user === null || ! $user->is_active || $token === null || ! $token->can($ability)) {
            throw new AuthenticationFailedException(__('api.errors.unauthenticated'));
        }

        return $next($request);
    }
}
