<?php

namespace App\Http\Middleware;

use App\Support\Mcp\McpOAuthChallenge;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateOptionalMcpOAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->bearerToken()) {
            return $next($request);
        }

        $guard = Auth::guard('oauth');
        $user = $guard->user();

        if (! $user) {
            return response()->json(['message' => 'Invalid MCP access token.'], 401, [
                'WWW-Authenticate' => McpOAuthChallenge::header('invalid_token'),
            ]);
        }

        if (! $user->tokenCan('mcp:use')) {
            return response()->json(['message' => 'Insufficient MCP access token scope.'], 403, [
                'WWW-Authenticate' => McpOAuthChallenge::header('insufficient_scope'),
            ]);
        }

        if ($user->is_blocked) {
            return response()->json([
                'message' => 'Your account has been blocked. Please contact support.',
            ], 403);
        }

        Auth::shouldUse('oauth');
        Auth::setUser($user);

        return $next($request);
    }
}
