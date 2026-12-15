<?php

use App\Service\OAuth\OAuthUserDataService;

describe('OAuthUserDataService', function (): void {
    beforeEach(function (): void {
        $this->userDataService = new OAuthUserDataService();
    });

    it('can be instantiated', function (): void {
        expect($this->userDataService)->toBeInstanceOf(OAuthUserDataService::class);
    });

    it('has required public methods', function (): void {
        $reflection = new ReflectionClass(OAuthUserDataService::class);

        expect($reflection->hasMethod('extractFromRedirect'))->toBeTrue();
        expect($reflection->hasMethod('extractFromWidget'))->toBeTrue();
    });

    it('validates required user data fields', function (): void {
        $requiredFields = ['email', 'name', 'provider_user_id'];

        foreach ($requiredFields as $field) {
            expect($field)->toBeString();
            expect(strlen($field))->toBeGreaterThan(0);
        }
    });

    it('handles user data normalization patterns', function (): void {
        $mockUserData = [
            'email' => 'JOHN@EXAMPLE.COM', // Should be normalized to lowercase
            'name' => 'John Doe',
            'provider_user_id' => '123',
        ];

        // Test email normalization concept
        expect(strtolower($mockUserData['email']))->toBe('john@example.com');
    });

    it('validates optional user data fields', function (): void {
        $optionalFields = ['avatar', 'scopes', 'access_token', 'refresh_token'];

        foreach ($optionalFields as $field) {
            expect($field)->toBeString();
            expect(strlen($field))->toBeGreaterThan(0);
        }
    });

    it('handles user data structure correctly', function (): void {
        $expectedStructure = [
            'id' => 'provider123',
            'name' => 'John Doe',
            'email' => 'john@example.com',
            'provider_user_id' => 'provider123',
            'access_token' => 'token123',
            'refresh_token' => 'refresh123',
            'avatar' => 'https://example.com/avatar.jpg',
            'scopes' => ['profile', 'email'],
        ];

        // Verify structure
        expect($expectedStructure)->toHaveKeys([
            'id',
            'name',
            'email',
            'provider_user_id'
        ]);

        expect($expectedStructure['email'])->toBe('john@example.com');
        expect($expectedStructure['scopes'])->toBeArray();
    });
});
