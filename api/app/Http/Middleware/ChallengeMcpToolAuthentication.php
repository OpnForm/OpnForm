<?php

namespace App\Http\Middleware;

use App\Support\Mcp\McpOAuthChallenge;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ChallengeMcpToolAuthentication
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($request->bearerToken() || $response->getStatusCode() !== 200 || $request->json('method') !== 'tools/call') {
            return $response;
        }

        $result = json_decode((string) $response->getContent(), true)['result'] ?? null;

        if (($result['isError'] ?? false) !== true || empty($result['_meta']['mcp/www_authenticate'])) {
            return $response;
        }

        // ChatGPT consumes the tool-level result to open its account-linking UI.
        // These metadata fields select the response format only, after access was denied.
        foreach (['openai/session', 'openai/subject', 'openai/locale', 'webplus/i18n'] as $key) {
            $value = $request->json('params._meta.'.$key);
            if (is_string($value) && trim($value) !== '') {
                return $response;
            }
        }

        $response->setStatusCode(401);
        $response->headers->set('WWW-Authenticate', McpOAuthChallenge::header());

        return $response;
    }
}
