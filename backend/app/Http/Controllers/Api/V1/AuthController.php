<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\AuthTokenResource;
use App\Http\Resources\UserResource;
use App\Services\Auth\JwtService;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;

class AuthController extends Controller
{
    public function __construct(private readonly JwtService $jwt) {}

    public function register(RegisterRequest $request): JsonResponse
    {
        $payload = $this->jwt->register(
            $request->name,
            $request->email,
            $request->password,
        );

        return (new AuthTokenResource($payload))
            ->response()
            ->setStatusCode(201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $payload = $this->jwt->login($request->only('email', 'password'));
        } catch (AuthenticationException $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        }

        return (new AuthTokenResource($payload))->response();
    }

    public function logout(): JsonResponse
    {
        $this->jwt->logout();

        return response()->json(['message' => 'Logged out successfully.']);
    }

    public function refresh(): JsonResponse
    {
        try {
            $payload = $this->jwt->refresh();
        } catch (AuthenticationException $e) {
            return response()->json(['message' => $e->getMessage()], 401);
        }

        return (new AuthTokenResource($payload))->response();
    }

    public function me(): JsonResponse
    {
        return (new UserResource($this->jwt->me()))->response();
    }
}
