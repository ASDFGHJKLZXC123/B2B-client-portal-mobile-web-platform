<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Auth\AuthenticationException;
use Tymon\JWTAuth\Exceptions\JWTException;

class JwtService
{
    /**
     * Register a new user, assign the default role, and return a token payload.
     */
    public function register(string $name, string $email, string $password): array
    {
        $user = User::create([
            'name'     => $name,
            'email'    => $email,
            'password' => $password, // cast to 'hashed' in User model
        ]);

        $user->assignRole('client');

        $token = auth('api')->login($user);

        return $this->tokenPayload($token, $user);
    }

    /**
     * Attempt login and return token data, or throw on bad credentials.
     *
     * @throws AuthenticationException
     */
    public function login(array $credentials): array
    {
        $token = auth('api')->attempt($credentials);

        if (! $token) {
            throw new AuthenticationException('Invalid credentials.');
        }

        return $this->tokenPayload($token, auth('api')->user());
    }

    /**
     * Invalidate the current token (blacklisted).
     */
    public function logout(): void
    {
        auth('api')->logout(true); // true = invalidate/blacklist
    }

    /**
     * Rotate the current token and return fresh token data.
     *
     * @throws AuthenticationException
     */
    public function refresh(): array
    {
        try {
            $token = auth('api')->refresh();
            $user  = auth('api')->setToken($token)->user();
        } catch (JWTException $e) {
            throw new AuthenticationException('Token cannot be refreshed.');
        }

        return $this->tokenPayload($token, $user);
    }

    /**
     * Return the authenticated user with roles and permissions loaded.
     */
    public function me(): User
    {
        return auth('api')->user()->load('roles', 'permissions');
    }

    private function tokenPayload(string $token, User $user): array
    {
        return [
            'access_token' => $token,
            'token_type'   => 'bearer',
            'expires_in'   => auth('api')->factory()->getTTL() * 60,
            'user'         => $user->load('roles', 'permissions'),
        ];
    }
}
