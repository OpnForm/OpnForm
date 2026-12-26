<?php

namespace App\Service\Integrations;

use App\Events\Models\FormIntegrationsEventCreated;
use App\Models\Integration\FormIntegration;
use App\Models\Integration\FormIntegrationsEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

readonly class RecordWebhookOutcome
{
    private const int FAILURE_LIMIT = 3;
    private const int WINDOW_SECONDS = 900;
    private const array CONFIGURATION_ERRORS = [401, 403, 404, 405, 410];

    public function __construct(private RedisWebhookFailureStreak $redisFailureStreak)
    {
    }

    /**
     * @param array<string, mixed> $attributes
     */
    public function handle(
        FormIntegration $snapshot,
        array $attributes,
        ?FormIntegrationsEvent $attempt
    ): FormIntegrationsEvent {
        $code = $attributes['data']['status'] ?? null;
        $code = $attributes['status'] === FormIntegrationsEvent::STATUS_ERROR
            && in_array($code, self::CONFIGURATION_ERRORS, true) ? $code : null;
        $trackFailures = $snapshot->pausesOnRepeatedFailures() && $attributes['status'] !== 'skipped';
        $reachedLimit = $trackFailures ? $this->redisFailureStreak->reachedLimit(
            $snapshot,
            $code,
            self::WINDOW_SECONDS,
            self::FAILURE_LIMIT,
        ) : false;

        $event = DB::transaction(function () use ($snapshot, $attributes, $attempt, $code, $reachedLimit): FormIntegrationsEvent {
            if ($reachedLimit !== false) {
                $integration = FormIntegration::query()->lockForUpdate()->find($snapshot->id);
                if ($integration?->status === FormIntegration::STATUS_ACTIVE
                    && ($integration->failure_streak['version'] ?? null) === ($snapshot->failure_streak['version'] ?? null)) {
                    if ($reachedLimit === null) {
                        $this->updateFailureStreak($integration, $code, $attributes);
                    } else {
                        $this->deactivate($integration, $code, $attributes);
                    }
                }
            }

            if (!$attempt) {
                $event = $snapshot->events()->make($attributes);
                $event->saveWithoutCreationNotification();

                return $event;
            }

            $attributes['data'] = array_merge((array) $attempt->data, $attributes['data']);
            $attempt->update($attributes);

            return $attempt;
        });

        if (!$attempt || $event->status === FormIntegrationsEvent::STATUS_ERROR) {
            DB::afterCommit(function () use ($event): void {
                try {
                    FormIntegrationsEventCreated::dispatch($event);
                } catch (\Throwable $exception) {
                    Log::error('Integration outcome notification could not be queued', [
                        'integration_event_id' => $event->id,
                        'exception_type' => $exception::class,
                    ]);
                }
            });
        }

        return $event;
    }

    private function updateFailureStreak(FormIntegration $integration, ?int $code, array &$attributes): void
    {
        $streak = $integration->failure_streak ?? [];

        if ($code === null) {
            if (isset($streak['code'])) {
                $integration->failure_streak = array_intersect_key($streak, ['version' => true, 'resume_after' => true]);
                $integration->saveQuietly();
            }
            return;
        }

        $now = now()->getTimestamp();
        $failures = $code === ($streak['code'] ?? null)
            ? array_values(array_filter($streak['failures'], fn (int $time): bool => $time >= $now - self::WINDOW_SECONDS))
            : [];
        $failures[] = $now;

        $integration->failure_streak = array_merge($streak, ['code' => $code, 'failures' => $failures]);
        if (count($failures) >= self::FAILURE_LIMIT) {
            $this->deactivate($integration, $code, $attributes);

            return;
        }

        $integration->saveQuietly();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function deactivate(FormIntegration $integration, int $code, array &$attributes): void
    {
        $streak = array_intersect_key($integration->failure_streak ?? [], ['version' => true, 'resume_after' => true]);
        $integration->status = FormIntegration::STATUS_INACTIVE;
        $integration->failure_streak = $streak + ['auto_disabled' => true];
        $integration->saveQuietly();

        $attributes['data']['automatic_deactivation'] = "Disabled automatically after three consecutive HTTP {$code} failures within 15 minutes. Check the integration settings before reactivating it.";
    }
}
