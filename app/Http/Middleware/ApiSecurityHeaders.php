<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiSecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->query->has('sort')) {
            $allowed = ['id', '-id', 'nis', '-nis', 'nama', '-nama', 'tgl_masuk', '-tgl_masuk', 'status', '-status', 'created_at', '-created_at', 'tanggal', '-tanggal', 'periode', '-periode'];
            $sort = $request->query('sort');
            if (! is_string($sort) || ! in_array($sort, $allowed, true)) {
                return response()->json([
                    'error' => [
                        'code' => 'VALIDATION_ERROR',
                        'message' => __('api.errors.validation'),
                        'details' => [['field' => 'sort', 'message' => 'Kolom sort tidak dikenali.']],
                    ],
                ], 422);
            }
        }
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), geolocation=(), microphone=()');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        if ($request->bearerToken() !== null || $request->is('api/*')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }
        if (app()->isProduction()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        return $response;
    }
}
