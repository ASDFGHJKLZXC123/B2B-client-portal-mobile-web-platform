<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tymon\JWTAuth\Exceptions\JWTException;
use Tymon\JWTAuth\Exceptions\TokenExpiredException;
use Tymon\JWTAuth\Facades\JWTAuth;

class JwtAuthenticate
{
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $user = JWTAuth::parseToken()->authenticate();
        } catch (TokenExpiredException) {
            return response()->json(['message' => 'Token expired.'], 401);
        } catch (JWTException) {
            return response()->json(['message' => 'Token invalid or missing.'], 401);
        }

        // Deactivated users lose API access immediately — no waiting for JWT expiry
        if ($user && ! $user->is_active) {
            return response()->json(['message' => 'Account has been deactivated.'], 401);
        }

        return $next($request);
    }
}
