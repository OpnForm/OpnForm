<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Support\Facades\Log;
use Laravel\Passport\Exceptions\OAuthServerException as PassportException;
use League\OAuth2\Server\Exception\OAuthServerException;
use Throwable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class Handler extends ExceptionHandler
{
    /**
     * A list of the exception types that are not reported.
     *
     * @var array<int, class-string<\Throwable>>
     */
    protected $dontReport = [
        MaxSubmissionsReachedException::class,
    ];

    /**
     * A list of the exception types that are not reported to Sentry.
     *
     * @var array
     */
    protected $sentryDontReport = [
        //
    ];

    /**
     * A list of the inputs that are never flashed for validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'password',
        'password_confirmation',
    ];

    /**
     * Convert an authentication exception into a response.
     */
    protected function unauthenticated($request, AuthenticationException $exception): JsonResponse|RedirectResponse
    {
        if ($request->routeIs('passport.authorizations.authorize')) {
            return redirect(app(\App\Service\OAuth\McpOAuthSessionService::class)->beginAuthorization($request));
        }

        return response()->json(['message' => $exception->getMessage()], 401);
    }

    public function report(Throwable $exception): void
    {
        if ($this->shouldReport($exception)) {
            if (app()->bound('sentry') && $this->sentryShouldReport($exception)) {
                app('sentry')->captureException($exception);
                Log::debug('Un-handled Exception: ' . $exception->getMessage(), [
                    'exception' => $exception,
                    'file' => $exception->getFile(),
                    'line' => $exception->getLine(),
                    'trace' => $exception->getTrace(),
                ]);
            }
        }

        parent::report($exception);
    }

    protected function shouldntReport(Throwable $e): bool
    {
        if ((! $e instanceof PassportException && ! $e instanceof OAuthServerException)
            || ! $this->container->bound('request')) {
            return parent::shouldntReport($e);
        }

        $request = $this->container->make('request');

        // Passport renders refresh failures and reports rejected bearer tokens itself.
        // Keep the OAuth responses while excluding these expected client errors.
        if ($e instanceof PassportException && $e->statusCode() === 401
            && $request->routeIs('passport.token') && $request->input('grant_type') === 'refresh_token') {
            $previous = $e->getPrevious();
            if ($previous instanceof OAuthServerException
                && in_array($previous->getErrorType(), ['invalid_request', 'invalid_grant'], true)) {
                return true;
            }
        }

        if ($e instanceof OAuthServerException && $e->getHttpStatusCode() === 401
            && $e->getErrorType() === 'access_denied' && $request->is('mcp')) {
            return true;
        }

        return parent::shouldntReport($e);
    }

    public function render($request, Throwable $e): Response
    {
        if ($e instanceof FeatureAccessDeniedException) {
            return response()->json([
                'message' => $e->getMessage(),
                'feature' => $e->feature,
                'required_tier' => $e->requiredTier,
                'current_tier' => $e->currentTier,
            ], 402);
        }

        if ($this->shouldReport($e) && ! in_array(app()->environment(), ['testing'])) {
            Log::channel('slack_errors')->error('Exception', [
                'exception' => $e,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTrace()
            ]);
        }

        return parent::render($request, $e);
    }

    private function sentryShouldReport(Throwable $e): bool
    {
        foreach ($this->sentryDontReport as $exceptionType) {
            if ($e instanceof $exceptionType) {
                return false;
            }
        }

        return true;
    }
}
