<?php

namespace App\Service\OAuth;

use App\Http\Controllers\Auth\Traits\ManagesJWT;
use App\Http\Resources\OAuthProviderResource;
use App\Integrations\OAuth\OAuthProviderService;
use App\Service\OAuth\OAuthProviderService as OAuthProviderServiceClass;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Orchestrates the OAuth authentication and integration flows.
 * Handles:
 * - OAuth redirect initiation with state token generation
 * - OAuth callback processing (authorization code exchange)
 * - Widget-based OAuth flows (Google One Tap)
 * - Intent routing (auth vs integration)
 * - Error handling and validation
 *
 * Delegates specific responsibilities to specialized services:
 * - OAuthContextService: Context/metadata storage
 * - OAuthUserDataService: User data extraction
 * - OAuthUserService: User creation/lookup
 * - OAuthInviteService: Invite validation
 */
class OAuthFlowOrchestrator
{
    use ManagesJWT;

    public const string INTENT_AUTH = 'auth';
    public const string INTENT_INTEGRATION = 'integration';
    public const string INTENT_FORMS_IMPORT = 'forms_import';
    public const array INTENTS = [self::INTENT_AUTH, self::INTENT_INTEGRATION, self::INTENT_FORMS_IMPORT];

    public function __construct(
        private readonly OAuthContextService $contextService,
        private readonly OAuthInviteService $inviteService,
        private readonly OAuthUserDataService $userDataService,
        private readonly OAuthUserService $oauthUserService,
        private readonly OAuthProviderServiceClass $oauthProviderService
    ) {
    }

    /**
     * Process OAuth redirect request
     * Stores context with UTM data and generates state token for security
     * @param array<string, mixed> $params
     */
    public function processRedirect(string $provider, array $params): array
    {
        try {
            $providerService = OAuthProviderService::from($provider);
        } catch (\ValueError) {
            abort(400, "Invalid OAuth provider: {$provider}");
        }
        $intent = $params['intent'];
        $inviteToken = $params['invite_token'] ?? null;

        // Validate intent requirements
        $this->validateIntentRequirements($intent, $providerService);

        // Handle invite validation for auth flows
        $invitedEmail = null;
        if ($inviteToken && $intent === self::INTENT_AUTH) {
            $invitedEmail = $this->inviteService->getInvitedEmail($inviteToken);
        }

        // Store context and get state token
        $stateToken = $this->contextService->storeContext([
            'provider' => $provider,
            'user_id' => Auth::id(),
            'intent' => $intent,
            'utm_data' => $params['utm_data'] ?? null,
            'invited_email' => $invitedEmail,
            'invite_token' => $inviteToken,
            'intention' => $params['intention'] ?? null,
            'autoClose' => $params['autoClose'] ?? false,
        ]);

        // Configure OAuth driver
        $driver = $providerService->getDriver();
        $scopes = $driver->getScopesForIntent($intent);

        // Generic approach: Set email restrictions if supported
        $this->inviteService->configureDriverEmailRestrictions($driver, $invitedEmail);

        // Set scopes
        if (!empty($scopes)) {
            $driver->setScopes($scopes);
        }

        // Set state parameter for OAuth flow
        $driver->setState($stateToken);

        return [
            'url' => $driver->getRedirectUrl(),
            'state' => $stateToken
        ];
    }

    /**
     * Process OAuth callback
     * Retrieves context from state token and creates/authenticates user
     * @param array<string, mixed> $params
     */
    public function processCallback(string $provider, array $params): JsonResponse
    {
        try {
            $providerService = OAuthProviderService::from($provider);
        } catch (\ValueError) {
            return response()->json(['error' => "Invalid OAuth provider: {$provider}"], 400);
        }

        // Get context using state token from OAuth callback
        $stateToken = $params['state'] ?? null;
        $context = is_string($stateToken) ? $this->contextService->getContext($stateToken) : null;

        if (!$context || ($context['provider'] ?? null) !== $provider
            || ($context['user_id'] ?? null) !== Auth::id()) {
            return response()->json(['error' => 'OAuth context expired or invalid state'], 419);
        }

        $context = $this->contextService->consumeContext($stateToken);
        if (!$context) {
            return response()->json(['error' => 'OAuth context expired or invalid state'], 419);
        }

        try {
            // A declined or incomplete redirect also ends this single-use attempt.
            if ($providerService === OAuthProviderService::Google) {
                if (($params['error'] ?? null) === 'access_denied') {
                    return response()->json(['error' => 'oauth_access_denied'], 400);
                }

                $code = $params['code'] ?? null;
                if (array_key_exists('error', $params) || !is_string($code) || trim($code) === '') {
                    return response()->json(['error' => 'oauth_incomplete'], 400);
                }
            }

            $userData = $this->userDataService->extractFromRedirect($providerService);
            return $this->handleIntent(
                $context['intent'],
                $providerService,
                $userData,
                $context['invite_token'] ?? null,
                $context['invited_email'] ?? null
            );
        } finally {
            $this->contextService->clearContext($stateToken);
        }
    }

    /**
     * Process widget-based OAuth callback
     * Handles widget flows (Google One Tap) that don't use state tokens
     * Extracts and stores context for user creation
     */
    public function processWidgetCallback(string $service, Request $request): JsonResponse
    {
        try {
            $providerService = OAuthProviderService::from($service);
        } catch (\ValueError) {
            return response()->json(['error' => "Invalid OAuth provider: {$service}"], 400);
        }
        $intent = $request->input('intent');
        $inviteToken = $request->input('invite_token');

        // Validate intent requirements
        try {
            $this->validateIntentRequirements($intent, $providerService);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        }

        // Handle invite validation for auth flows
        $invitedEmail = null;
        if ($inviteToken && $intent === self::INTENT_AUTH) {
            $invitedEmail = $this->inviteService->getInvitedEmail($inviteToken);
        }

        // Get user data from widget
        $userData = $this->userDataService->extractFromWidget($providerService, $request);

        // Store widget context for later retrieval during user creation
        $context = [
            'intent' => $intent,
            'utm_data' => $request->input('utm_data'),
            'invite_token' => $inviteToken,
            'invited_email' => $invitedEmail,
        ];
        $this->contextService->storeWidgetContext($context);

        $result = $this->handleIntent($intent, $providerService, $userData, $inviteToken, $invitedEmail);
        $this->contextService->clearWidgetContext();

        return $result;
    }

    /**
     * Handle intent-based flow
     */
    private function handleIntent(
        string $intent,
        OAuthProviderService $providerService,
        array $userData,
        ?string $inviteToken = null,
        ?string $invitedEmail = null
    ): JsonResponse {
        return match ($intent) {
            self::INTENT_AUTH => $this->handleAuthenticationFlow(
                $providerService,
                $userData,
                $inviteToken,
                $invitedEmail
            ),
            self::INTENT_INTEGRATION, self::INTENT_FORMS_IMPORT => $this->handleIntegrationFlow(
                $providerService,
                $userData
            ),
            default => response()->json(['error' => 'Invalid intent'], 400)
        };
    }

    /**
     * Handle authentication flow (create user + authenticate)
     * OAuthUserService will retrieve UTM data directly from context service
     * @param array<string, mixed> $userData
     */
    private function handleAuthenticationFlow(
        OAuthProviderService $providerService,
        array $userData,
        ?string $inviteToken = null,
        ?string $invitedEmail = null
    ): JsonResponse {
        // Generic email validation (no provider-specific logic)
        try {
            $this->inviteService->validateEmailRestrictions($userData['email'], $invitedEmail);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            return response()->json(['error' => $e->getMessage()], $e->getStatusCode());
        }

        // Find or create user
        $user = $this->oauthUserService->findOrCreateUser($userData, $providerService, $inviteToken);

        // Create/update OAuth provider record
        $this->oauthProviderService->createOrUpdateProvider($user, $providerService, $userData, isLogin: true);

        // sendLoginResponse() automatically handles 2FA check and blocked user check
        return $this->sendLoginResponse($user, [
            'method' => 'oauth',
            'provider' => $providerService->value,
        ]);
    }

    /**
     * Handle integration flow (connect OAuth provider to existing user)
     */
    private function handleIntegrationFlow(OAuthProviderService $providerService, array $userData): JsonResponse
    {
        if (!Auth::check()) {
            return response()->json(['error' => 'Authentication required for integration connections'], 401);
        }

        /** @var \App\Models\User $user */
        $user = Auth::user();

        // Create/update OAuth provider record
        $oauthProvider = $this->oauthProviderService->createOrUpdateProvider(
            $user,
            $providerService,
            $userData
        );

        // Retrieve context data (autoClose and intention from stored context)
        $context = $this->contextService->getContext() ?? [];

        return response()->json([
            'provider' => OAuthProviderResource::make($oauthProvider),
            'autoClose' => $context['autoClose'] ?? false,
            'intention' => $context['intention'] ?? null,
        ]);
    }

    private function validateIntentRequirements(string $intent, OAuthProviderService $providerService): void
    {
        if (in_array($intent, [self::INTENT_INTEGRATION, self::INTENT_FORMS_IMPORT], true) && !Auth::check()) {
            abort(401, 'Integration requires authentication');
        }

        if (!$providerService->supportsIntent($intent)) {
            abort(400, "Service {$providerService->value} does not support intent {$intent}");
        }
    }
}
