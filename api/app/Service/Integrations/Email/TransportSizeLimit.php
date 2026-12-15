<?php

namespace App\Service\Integrations\Email;

use Aws\Exception\AwsException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

final class TransportSizeLimit
{
    public static function exceededBy(?string $transport, int $bytes): bool
    {
        // Only apply known SES API quotas. SMTP limits depend on the receiving server.
        // https://docs.aws.amazon.com/ses/latest/dg/quotas.html
        return match ($transport) {
            'ses' => $bytes > 10 * 1024 * 1024,
            'ses-v2' => $bytes > 40 * 1024 * 1024,
            default => false,
        };
    }

    public static function isRejection(\Throwable $error): bool
    {
        for ($cause = $error; $cause; $cause = $cause->getPrevious()) {
            if ($cause instanceof AwsException && in_array($cause->getCommand()->getName(), ['SendRawEmail', 'SendEmail'], true)) {
                if ($cause->isConnectionError()) {
                    return false;
                }
                if ($cause->getStatusCode() === 413 || in_array($cause->getAwsErrorCode(), ['MessageTooLarge', 'RequestEntityTooLarge'], true)) {
                    return true;
                }
                return self::mentionsSizeLimit($cause->getAwsErrorMessage() ?? '');
            }

            if ($cause instanceof TransportExceptionInterface && in_array($cause->getCode(), [550, 552, 554], true)) {
                // Symfony wraps the raw reply. Only the leading enhanced code is
                // authoritative, never digits in a host, address or diagnostic.
                $reply = $cause->getMessage();
                if (preg_match('/(?:^|, with message ")(?:550|552|554)[ -]+([245]\.\d{1,3}\.\d{1,3})(?=\s|"|$)/', $reply, $matches)
                    && $matches[1] !== '5.0.0') {
                    return in_array($matches[1], ['5.2.3', '5.3.4'], true);
                }

                return self::mentionsSizeLimit($reply);
            }
        }

        return false;
    }

    private static function mentionsSizeLimit(string $message): bool
    {
        return preg_match('/\b(?:message|email|payload|request)(?: size| length)? (?:is )?too (?:large|big|long)\b/i', $message) === 1
            || preg_match('/\bmessage (?:size|length) (?:is )?(?:more than|greater than|larger than|exceeds?) (?:the )?(?:\d+|maximum|allowed|limit|fixed)\b/i', $message) === 1
            || preg_match('/\bmessage exceeds (?:the )?(?:fixed )?(?:maximum |allowed )?(?:message )?size\b|\bmessage size(?: limit)? exceeded\b/i', $message) === 1;
    }
}
