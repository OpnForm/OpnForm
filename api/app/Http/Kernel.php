<?php

namespace App\Http;

use App\Http\Middleware\AcceptsJsonMiddleware;
use App\Http\Middleware\AuthenticateJWT;
use App\Http\Middleware\AuthenticateWithJwtOrSanctum;
use App\Http\Middleware\CustomDomainRestriction;
use App\Http\Middleware\DevCorsMiddleware;
use App\Http\Middleware\ImpersonationMiddleware;
use App\Http\Middleware\IsAdmin;
use App\Http\Middleware\IsModerator;
use App\Http\Middleware\IsNotSubscribed;
use App\Http\Middleware\IsSubscribed;
use App\Http\Middleware\RequireFeature;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Routing\Router;
use App\Http\Middleware\CheckUserIsBlocked;
use App\Http\Middleware\EnsureCloudInstance;
use App\Http\Middleware\EnsureSelfHostedInstance;
use App\Http\Middleware\ConsumeMcpOAuthLoginTicket;
use App\Http\Middleware\AuthenticateOptionalMcpOAuth;
use App\Http\Middleware\RecordMcpUsage;
use App\Http\Middleware\ThrottleFormSummary;
use App\Http\Middleware\EnsureMcpEnabled;
use App\Http\Middleware\EnsureMcpGuestDraftsEnabled;

class Kernel extends HttpKernel
{
    /**
     * The application's global HTTP middleware stack.
     *
     * These middleware are run during every request to your application.
     *
     * @var array
     */
    protected $middleware = [
        \Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks::class,
        //         \App\Http\Middleware\TrustHosts::class,
        \App\Http\Middleware\TrustProxies::class,
        DevCorsMiddleware::class,
        \Illuminate\Http\Middleware\HandleCors::class,
        \App\Http\Middleware\PreventRequestsDuringMaintenance::class,
        \Illuminate\Foundation\Http\Middleware\ValidatePostSize::class,
        \App\Http\Middleware\TrimStrings::class,
        \Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class,
        \App\Http\Middleware\SetLocale::class,
        AuthenticateJWT::class,
        CustomDomainRestriction::class,
        AcceptsJsonMiddleware::class,
    ];

    /**
     * The priority-sorted list of middleware.
     *
     * Forces non-global middleware to always be in the given order.
     *
     * @var string[]
     */
    protected $middlewarePriority = [
        \Illuminate\Foundation\Http\Middleware\HandlePrecognitiveRequests::class,
        \Illuminate\Cookie\Middleware\EncryptCookies::class,
        \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
        \Illuminate\Session\Middleware\StartSession::class,
        \Illuminate\View\Middleware\ShareErrorsFromSession::class,
        EnsureMcpEnabled::class,
        EnsureMcpGuestDraftsEnabled::class,
        AuthenticateJWT::class,
        AuthenticateWithJwtOrSanctum::class,
        \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequests::class,
        \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        \Illuminate\Contracts\Session\Middleware\AuthenticatesSessions::class,
        \Illuminate\Routing\Middleware\SubstituteBindings::class,
        \Illuminate\Auth\Middleware\Authorize::class,
    ];


    /**
     * The application's route middleware groups.
     *
     * @var array
     */
    protected $middlewareGroups = [
        'web' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            ConsumeMcpOAuthLoginTicket::class,
            // \Illuminate\Session\Middleware\AuthenticateSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'spa' => [
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
        ],

        'api' => [
            \App\Http\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,

            ImpersonationMiddleware::class,
            CheckUserIsBlocked::class,
        ],

        'api-external' => [
            \Illuminate\Routing\Middleware\ThrottleRequests::class . ':api',
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            CheckUserIsBlocked::class,
        ],
    ];

    /**
     * The application's route middleware.
     *
     * These middleware may be assigned to groups or used individually.
     *
     * @var array
     */
    protected $routeMiddleware = [
        'auth' => \App\Http\Middleware\Authenticate::class,
        'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
        'admin' => IsAdmin::class,
        'moderator' => IsModerator::class,
        'subscribed' => IsSubscribed::class,
        'not-subscribed' => IsNotSubscribed::class,
        'feature' => RequireFeature::class,     // Usage: ->middleware('feature:custom_domain')
        'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
        'can' => \Illuminate\Auth\Middleware\Authorize::class,
        'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
        'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
        'signed' => \Illuminate\Routing\Middleware\ValidateSignature::class,
        'throttle' => \Illuminate\Routing\Middleware\ThrottleRequests::class,
        'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,

        'protected-form' => \App\Http\Middleware\Form\ProtectedForm::class,

        'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
        'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
        'auth.multi' => \App\Http\Middleware\AuthenticateWithJwtOrSanctum::class,
        'auth.mcp.optional' => AuthenticateOptionalMcpOAuth::class,
        'observe.mcp' => RecordMcpUsage::class,
        'mcp.enabled' => EnsureMcpEnabled::class,
        'mcp.guest-drafts' => EnsureMcpGuestDraftsEnabled::class,
        'throttle.form-summary' => ThrottleFormSummary::class,

        'cloud' => EnsureCloudInstance::class,  // Allow cloud instances only
        'self-hosted' => EnsureSelfHostedInstance::class, // Allow self-hosted instances only
    ];

    public function __construct(Application $app, Router $router)
    {
        parent::__construct($app, $router);

        $appEnv = (string) ($_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? 'production');

        if (!in_array($appEnv, ['testing', 'e2e'], true)) {
            $this->prependMiddlewareToGroup('api', 'throttle:internal-api');
        }
    }
}
