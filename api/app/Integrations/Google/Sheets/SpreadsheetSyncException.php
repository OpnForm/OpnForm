<?php

namespace App\Integrations\Google\Sheets;

use App\Integrations\Google\GoogleAuthenticationException;
use Google\Exception as GoogleClientException;
use Google\Service\Exception as GoogleServiceException;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\RequestException;
use RuntimeException;

class SpreadsheetSyncException extends RuntimeException
{
    public function __construct(
        private readonly string $operation,
        string $message,
        private readonly ?int $httpStatus = null,
        private readonly ?string $googleStatus = null,
        private readonly ?bool $fieldMaskMentioned = null,
    ) {
        parent::__construct($message);
    }

    public static function forRequest(string $operation, GoogleClientException|GuzzleException $exception): self
    {
        $status = match (true) {
            $exception instanceof GoogleServiceException => $exception->getCode(),
            $exception instanceof RequestException => $exception->getResponse()?->getStatusCode(),
            default => null,
        };
        $response = $exception instanceof GoogleServiceException && $status === 400
            ? json_decode($exception->getMessage(), true)
            : null;
        $providerMessage = $response['error']['message'] ?? null;

        // The SDK exception message contains the full response body. Retain only a known status and diagnostic flag.
        return new self(
            $operation,
            $status === 401 ? GoogleAuthenticationException::RECONNECT : "Google Sheets request failed ({$operation}).",
            $status !== null && $status >= 400 && $status <= 599 ? $status : null,
            ($response['error']['status'] ?? null) === 'INVALID_ARGUMENT' ? 'INVALID_ARGUMENT' : null,
            is_string($providerMessage) && preg_match('/\bfield[\s_-]*mask\b/i', $providerMessage) === 1 ? true : null,
        );
    }

    public function requiresReconnect(): bool
    {
        return $this->httpStatus === 401;
    }

    public function eventData(): array
    {
        return array_filter([
            'message' => $this->getMessage(),
            'operation' => $this->operation,
            'status' => $this->httpStatus,
            'google_status' => $this->googleStatus,
            'field_mask_mentioned' => $this->fieldMaskMentioned,
        ], fn (string|int|bool|null $value): bool => $value !== null);
    }
}
