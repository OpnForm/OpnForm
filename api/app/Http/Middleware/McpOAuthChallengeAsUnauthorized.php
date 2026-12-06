<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * An account tool called without an MCP token answers with its OAuth challenge in the tool
 * result's _meta (App\Mcp\ToolInvoker), the way ChatGPT expects it. Other MCP clients follow the
 * MCP authorization spec and start signing in only on a 401 with the challenge in
 * WWW-Authenticate, so a tool call that carries none of the openai/* _meta ChatGPT sends gets
 * the same answer as a 401 with that header. Either way the tool does not run.
 *
 * Global and first, so Laravel MCP's generic challenge, which it puts on every 401, does not
 * replace this one.
 */
final class McpOAuthChallengeAsUnauthorized
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$request->is('mcp') || $response->getStatusCode() !== Response::HTTP_OK || $this->fromChatGpt($request)) {
            return $response;
        }

        $content = $response->getContent();
        $payload = is_string($content) ? json_decode($content, true) : null;
        $challenge = is_array($payload) ? ($payload['result']['_meta']['mcp/www_authenticate'][0] ?? null) : null;

        if (is_string($challenge) && $challenge !== '') {
            $response->setStatusCode(Response::HTTP_UNAUTHORIZED);
            $response->headers->set('WWW-Authenticate', $challenge);
        }

        return $response;
    }

    private function fromChatGpt(Request $request): bool
    {
        $meta = $request->json('params._meta');

        return is_array($meta) && collect(array_keys($meta))->contains(
            fn ($key) => is_string($key) && Str::startsWith($key, 'openai/')
        );
    }
}
