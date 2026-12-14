<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        if ($request->is('first-login/password') || $request->is('logout') || $request->is('login') || $request->is('up')) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'success' => false,
                'message' => 'Please change your temporary password before continuing.',
                'redirect' => route('password.first-login'),
            ], 403);
        }

        return redirect()->route('password.first-login');
    }
}
