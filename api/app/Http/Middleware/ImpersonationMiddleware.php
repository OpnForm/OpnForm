<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Tymon\JWTAuth\Exceptions\JWTException;
use Symfony\Component\HttpFoundation\Response;

class ImpersonationMiddleware
{
    public const string ADMIN_LOG_PREFIX = '[admin_action] ';

    public const array LOG_ROUTES = [
        'open.forms.integrations.events.retry',
        'open.forms.store',
        'open.forms.update',
        'open.forms.duplicate',
        'open.forms.regenerate-link',
    ];

    public const array ALLOWED_ROUTES = [
        'logout',

        // Forms
        'forms.ai.generate',
        'forms.ai.show',
        'forms.assets.show',
        'forms.show',
        'forms.answer',
        'forms.fetchSubmission',
        'open.forms.index-all',
        'open.forms.show',
        'open.forms.import',
        'open.forms.store',
        'open.forms.assets.upload',
        'open.forms.update',
        'open.forms.duplicate',
        'open.forms.regenerate-link',
        'open.forms.submissions.index',
        'open.forms.submissions.file',
        'open.forms.submissions.export',
        'open.providers',
        'open.forms.integrations.index',
        'open.forms.integrations.events',
        'open.forms.integrations.events.retry',
        'open.forms.pdf-templates.index',
        'open.forms.pdf-templates.show',
        'open.forms.pdf-templates.download',
        'open.forms.pdf-templates.submission.signed-url',
        'open.forms.pdf-templates.preview.signed-url',
        'open.forms.pdf-templates.preview-signed',

        // Workspaces
        'open.workspaces.index',
        'open.workspaces.create',
        'open.workspaces.delete',
        'open.workspaces.save-custom-domains',
        'open.workspaces.custom-domain-verification',
        'open.workspaces.databases.search',
        'open.workspaces.databases.show',
        'open.workspaces.form.stats',
        'open.workspaces.forms.index',
        'open.workspaces.users.index',

        'templates.index',
        'templates.create',
        'templates.update',
        'templates.show',

        'user.current',
        'local.temp',
        'vapor.signed-storage-url',
        'upload-file'
    ];

    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        try {
            $guard = jwt_guard();
            $payload = $guard->check() ? $guard->payload() : null;
            if (! $payload?->get('impersonating')) {
                return $next($request);
            }
        } catch (JWTException $e) {
            return $next($request);
        }

        // Check that route is allowed
        $routeName = $request->route()->getName();
        if (!in_array($routeName, self::ALLOWED_ROUTES)) {
            return response([
                'message' => 'Unauthorized when impersonating',
                'route' => $routeName,
                'impersonator' => $payload->get('impersonator_id'),
                'impersonated_account' => Auth::id(),
                'url' => $request->url(),
            ], 403);
        }
        if (in_array($routeName, self::LOG_ROUTES)) {
            Log::warning(self::ADMIN_LOG_PREFIX . 'Impersonator action', [
                'route' => $routeName,
                'url' => $request->url(),
                'impersonated_account' => Auth::id(),
                'impersonator' => $payload->get('impersonator_id'),
            ]);
        }

        return $next($request);
    }
}
