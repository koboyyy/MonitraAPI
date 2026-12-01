<?php

namespace App\Http\Middleware;

use App\Exceptions\ConflictException;
use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class IdempotencyMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            return $next($request);
        }

        if (mb_strlen($key) > 255) {
            throw ValidationException::withMessages([
                'Idempotency-Key' => 'Panjang Idempotency-Key maksimal 255 karakter.',
            ]);
        }

        $userId = (int) $request->user()->getAuthIdentifier();
        $endpoint = $request->method().' '.$request->path();
        $existing = $this->find($userId, $key, $endpoint);

        if ($existing !== null) {
            return $this->replay($existing);
        }

        try {
            return DB::transaction(function () use ($request, $next, $userId, $key, $endpoint): Response {
                $idempotencyKey = IdempotencyKey::query()->create([
                    'user_id' => $userId,
                    'key' => $key,
                    'endpoint' => $endpoint,
                    'response_status' => 0,
                    'response_body' => '',
                ]);
                $response = $next($request);

                if ($response->isSuccessful()) {
                    $idempotencyKey->forceFill([
                        'response_status' => $response->getStatusCode(),
                        'response_body' => $response->getContent() ?: '',
                    ])->save();
                } else {
                    $idempotencyKey->delete();
                }

                return $response;
            }, attempts: 3);
        } catch (QueryException $exception) {
            if (! str_contains($exception->getMessage(), 'idempotency_keys')) {
                throw $exception;
            }

            $existing = $this->find($userId, $key, $endpoint);

            if ($existing === null) {
                throw $exception;
            }

            return $this->replay($existing);
        }
    }

    private function find(int $userId, string $key, string $endpoint): ?IdempotencyKey
    {
        return IdempotencyKey::query()
            ->where('user_id', $userId)
            ->where('key', $key)
            ->where('endpoint', $endpoint)
            ->first();
    }

    private function replay(IdempotencyKey $idempotencyKey): Response
    {
        if ($idempotencyKey->response_status < 200) {
            throw new ConflictException('Permintaan dengan Idempotency-Key tersebut masih diproses.');
        }

        return response($idempotencyKey->response_body, $idempotencyKey->response_status)
            ->header('Content-Type', 'application/json');
    }
}
