<?php

namespace App\Jobs\Form;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Posts one event to the instance's submission webhook (SUBMISSION_WEBHOOK_URL), signed like form
 * webhooks: X-Webhook-Signature is "sha256=" and the HMAC-SHA256 of the body with SUBMISSION_WEBHOOK_SECRET.
 * The event names the submission, not its answers: the receiver fetches it through the API.
 */
class SendSubmissionWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const EVENT_COMPLETED = 'submission.completed';
    public const EVENT_UPDATED = 'submission.updated';
    public const EVENT_DELETED = 'submission.deleted';

    public int $tries = 5;

    public int $timeout = 30;

    public function __construct(public array $payload)
    {
    }

    public function backoff(): array
    {
        return [10, 60, 300, 900];
    }

    public function handle(): void
    {
        $url = config('opnform.webhooks.submissions.url');
        if (!$url) {
            return;
        }

        $body = json_encode($this->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headers = [];
        if ($secret = config('opnform.webhooks.submissions.secret')) {
            $headers['X-Webhook-Signature'] = 'sha256=' . hash_hmac('sha256', $body, $secret);
        }

        // A redirect would turn the POST into a GET without the event, so it fails like an error.
        $response = Http::throw()
            ->withoutRedirecting()
            ->timeout(10)
            ->withHeaders($headers)
            ->withBody($body, 'application/json')
            ->post($url);
        if (!$response->successful()) {
            throw new RequestException($response);
        }
    }
}
