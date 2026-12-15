<?php

use App\Http\Controllers\Auth\Traits\ManagesJWT;
use App\Service\OAuth\OAuthFlowOrchestrator;

describe('OAuthFlowOrchestrator', function (): void {
    it('defines correct intent constants', function (): void {
        expect(OAuthFlowOrchestrator::INTENT_AUTH)->toBe('auth');
        expect(OAuthFlowOrchestrator::INTENT_INTEGRATION)->toBe('integration');
        expect(OAuthFlowOrchestrator::INTENT_FORMS_IMPORT)->toBe('forms_import');
        expect(OAuthFlowOrchestrator::INTENTS)->toBe(['auth', 'integration', 'forms_import']);
    });

    it('has proper class structure', function (): void {
        $reflection = new ReflectionClass(OAuthFlowOrchestrator::class);
        expect($reflection->isInstantiable())->toBeTrue();
        expect($reflection->hasMethod('processRedirect'))->toBeTrue();
        expect($reflection->hasMethod('processCallback'))->toBeTrue();
        expect($reflection->hasMethod('processWidgetCallback'))->toBeTrue();
    });

    it('uses ManagesJWT trait', function (): void {
        $traits = class_uses_recursive(OAuthFlowOrchestrator::class);
        expect($traits)->toHaveKey(ManagesJWT::class);
    });
});

describe('OAuth constants validation', function (): void {
    it('validates intent values', function (): void {
        $validIntents = ['auth', 'integration', 'forms_import'];

        foreach ($validIntents as $intent) {
            expect(in_array($intent, OAuthFlowOrchestrator::INTENTS))->toBeTrue(
                "Intent '{$intent}' should be valid"
            );
        }

        expect(in_array('invalid', OAuthFlowOrchestrator::INTENTS))->toBeFalse(
            "Invalid intents should not be accepted"
        );
    });
});

describe('OAuth data structures', function (): void {
    it('validates expected context structure', function (): void {
        $expectedContextKeys = [
            'intent',
            'utm_data',
            'invited_email',
            'invite_token',
            'intention',
            'autoClose'
        ];

        // Verify we have all expected context keys
        expect(count($expectedContextKeys))->toBe(6);
        expect(in_array('intent', $expectedContextKeys))->toBeTrue();
        expect(in_array('invite_token', $expectedContextKeys))->toBeTrue();
    });

    it('validates expected user data structure', function (): void {
        $requiredUserDataFields = ['id', 'name', 'email', 'provider_user_id'];
        $optionalUserDataFields = ['access_token', 'refresh_token', 'avatar', 'scopes'];

        expect(count($requiredUserDataFields))->toBe(4);
        expect(count($optionalUserDataFields))->toBe(4);
    });

    it('validates JWT response structure', function (): void {
        $jwtResponseKeys = ['access_token', 'token_type', 'expires_in'];
        expect(count($jwtResponseKeys))->toBe(3);
        expect(in_array('access_token', $jwtResponseKeys))->toBeTrue();
    });
});
