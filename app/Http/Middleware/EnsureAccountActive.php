<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && $user->role === 'graduate') {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            // Background checks (live refresh, notifications) get a plain 401
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['message' => 'This account is closed.'], 401);
            }

            return redirect()->route('login')->withErrors([
                'email' => 'This account is closed because the student has graduated.',
            ]);
        }

        return $next($request);
    }
}