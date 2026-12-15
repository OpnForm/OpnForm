<?php

use App\Enums\SettingsKey;
use App\Models\Setting;
use App\Service\Telemetry\SendTelemetryJob;
use App\Service\Telemetry\TelemetryEvent;
use App\Service\Telemetry\TelemetryService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

describe('SendTelemetryJob', function (): void {
    beforeEach(function (): void {
        Config::set('telemetry.enabled', true);
        Config::set('app.self_hosted', true); // Enable self-hosted for tests
        Config::set('telemetry.endpoint', 'https://test-endpoint.com/track');
        Config::set('telemetry.client_id', 'test-client-id');
        Config::set('telemetry.client_secret', 'test-client-secret');
        Config::set('app.front_url', 'https://forms.example.com/private?token=secret');
        // Set production environment (telemetry requires both production AND self-hosted)
        app()->detectEnvironment(fn (): string => 'production');
    });

    it('sends event when telemetry is enabled', function (): void {
        $instanceId = 'test-instance-id';
        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);

        Http::fake([
            'test-endpoint.com/track' => Http::response([], 200),
        ]);

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            []
        );

        $job->handle(
            app(TelemetryService::class)
        );

        Http::assertSent(function ($request): bool {
            return $request->url() === 'https://test-endpoint.com/track'
                && $request['type'] === 'track'
                && $request['payload']['properties']['instance_hostname'] === 'forms.example.com'
                && $request['payload']['name'] === TelemetryEvent::FORM_CREATED->value();
        });
    });

    it('does not send event when telemetry is disabled', function (): void {
        Config::set('telemetry.enabled', false);
        $instanceId = 'test-instance-id';
        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);

        Http::fake();

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            []
        );

        $job->handle(
            app(TelemetryService::class)
        );

        Http::assertNothingSent();
    });

    it('does not send event when instance id is missing', function (): void {
        Setting::where('key', SettingsKey::INSTANCE_ID->value)->delete();

        Http::fake();

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            []
        );

        $job->handle(
            app(TelemetryService::class)
        );

        Http::assertNothingSent();
    });

    it('includes profileId in event payload', function (): void {
        $instanceId = 'test-instance-id';
        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);

        Http::fake([
            'test-endpoint.com/track' => Http::response([], 200),
        ]);

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            ['custom' => 'property']
        );

        $job->handle(
            app(TelemetryService::class)
        );

        Http::assertSent(function ($request) use ($instanceId): bool {
            $payload = $request['payload'];
            return $payload['profileId'] === $instanceId
                && $payload['properties']['custom'] === 'property';
        });
    });

    it('includes paid license flag in event properties', function (): void {
        $instanceId = 'test-instance-id';
        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);
        $this->storeSelfHostedLicense([
            'license_key' => 'lic_telemetryjobpaid12345',
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\Cache::put('self_hosted_license_check', new \App\Service\License\LicenseCheckResult(status: 'active', lastChecked: now()), 3600);

        Http::fake([
            'test-endpoint.com/track' => Http::response([], 200),
        ]);

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            []
        );

        $job->handle(
            app(TelemetryService::class)
        );

        Http::assertSent(function ($request): bool {
            return $request['payload']['properties']['has_paid_license'] === true
                && !array_key_exists('license_key', $request['payload']['properties'])
                && !array_key_exists('license_id', $request['payload']['properties']);
        });
    });

    it('handles errors gracefully', function (): void {
        $instanceId = 'test-instance-id';
        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);

        Http::fake(function (): never {
            throw new \Exception('Network error');
        });

        $job = new SendTelemetryJob(
            TelemetryEvent::FORM_CREATED->value(),
            []
        );

        $job->handle(
            app(TelemetryService::class)
        );

        // Should not throw exception
        expect(true)->toBeTrue();
    });
});
