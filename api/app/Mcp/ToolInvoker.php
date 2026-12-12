<?php

namespace App\Mcp;

use App\Exceptions\FeatureAccessDeniedException;
use App\Support\Mcp\McpOAuthChallenge;
use Illuminate\Auth\AuthenticationException;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Transport\JsonRpcRequest;
use Throwable;

class ToolInvoker extends \Laravel\Mcp\Server\ToolInvoker
{
    protected function callHandler(callable $handler, JsonRpcRequest $request): mixed
    {
        try {
            return $handler();
        } catch (AuthenticationException $exception) {
            return $this->authenticationRequired($exception);
        } catch (FeatureAccessDeniedException $exception) {
            return Response::make(Response::error($exception->getMessage()))
                ->withMeta('opnform/error', [
                    'code' => 'plan_required',
                    'feature' => $exception->feature,
                    'required_tier' => $exception->requiredTier,
                ]);
        } catch (Throwable $throwable) {
            return $this->toErrorResponse($throwable);
        }
    }

    protected function authenticationRequired(AuthenticationException $exception): ResponseFactory
    {
        return Response::make(Response::error($exception->getMessage()))
            ->withMeta('mcp/www_authenticate', [McpOAuthChallenge::forAccountLinking()]);
    }
}
