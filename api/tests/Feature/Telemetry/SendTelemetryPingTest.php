<?php

use App\Enums\SettingsKey;
use App\Models\Setting;
use App\Service\Telemetry\TelemetryEvent;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

describe('SendTelemetryPing command', function (): void {
    beforeEach(function (): void {
        Config::set('telemetry.enabled', true);
        Config::set('app.self_hosted', true);
        Config::set('telemetry.endpoint', 'https://test-endpoint.com/track');
        Config::set('telemetry.client_id', 'test-client-id');
        Config::set('telemetry.client_secret', 'test-client-secret');
        Config::set('app.front_url', 'https://forms.example.com');
        app()->detectEnvironment(fn (): string => 'production');
    });

    afterEach(function (): void {
        Carbon::setTestNow();
    });

    it('includes paid license flag in ping identification and event properties', function (): void {
        Carbon::setTestNow(Carbon::parse('2026-01-01 05:00:00'));

        $instanceId = collect(range(1, 1000))
            ->map(fn ($index): string => "instance-{$index}")
            ->first(fn ($candidate): bool => hexdec(substr(md5($candidate), 0, 2)) % 24 === 5);

        Setting::set(SettingsKey::INSTANCE_ID, $instanceId);
        $this->storeSelfHostedLicense([
            'license_key' => 'lic_telemetrypingpaid12345',
            'status' => 'active',
        ]);
        \Illuminate\Support\Facades\Cache::put('self_hosted_license_check', new \App\Service\License\LicenseCheckResult(status: 'active', lastChecked: now()), 3600);

        Http::fake([
            'test-endpoint.com/track' => Http::response([], 200),
        ]);

        Artisan::call('telemetry:ping');

        Http::assertSentCount(2);
        Http::assertSent(function ($request): bool {
            return $request['type'] === 'identify'
                && $request['payload']['properties']['instance_hostname'] === 'forms.example.com'
                && $request['payload']['properties']['has_paid_license'] === true
                && $request['payload']['properties']['users_count'] === 0;
        });

        Http::assertSent(function ($request): bool {
            return $request['type'] === 'track'
                && $request['payload']['name'] === TelemetryEvent::INSTANCE_PING->value()
                && $request['payload']['properties']['instance_hostname'] === 'forms.example.com'
                && $request['payload']['properties']['has_paid_license'] === true;
        });
    });

    it('does not identify the instance or send a ping when telemetry is disabled', function (): void {
        Config::set('telemetry.enabled', false);
        Http::fake();

        Artisan::call('telemetry:ping');

        Http::assertNothingSent();
    });
});
