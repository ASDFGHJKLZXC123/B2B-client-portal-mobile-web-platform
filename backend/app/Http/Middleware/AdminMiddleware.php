<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = auth()->user();

        if (! auth()->check() || ! $user?->hasAnyRole(['admin', 'manager'])) {
            return redirect()->route('admin.login')
                ->with('error', 'Please log in with an admin or manager account.');
        }

        if (! $user->is_active) {
            auth()->logout();
            return redirect()->route('admin.login')
                ->with('error', 'Your account has been deactivated.');
        }

        // Prevent the browser from caching admin pages — back button after logout
        // must not reveal protected content.
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-cache, no-store, must-revalidate, private');
        $response->headers->set('Pragma', 'no-cache');
        $response->headers->set('Expires', '0');

        return $response;
    }
}
