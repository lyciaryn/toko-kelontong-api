<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CekPeran
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next, String ...$allowedRole): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->peran, $allowedRole, true)) {
            return response()->json([
                'message' => 'Anda tidak punya akses ke fitur ini.',
            ], 403);
        }

        return $next($request);
    }
}
