<?php

namespace App\Support\Mcp;

use Laravel\Passport\Passport;

final class McpOAuthKeyValidator
{
    /**
     * @return array<int, array{code: string, message: string}>
     */
    public function blockers(bool $environmentOnly = false): array
    {
        $privateKey = $this->configuredKey('private');
        $publicKey = $this->configuredKey('public');

        if ($privateKey === null && $publicKey === null && ! $environmentOnly) {
            $privatePath = Passport::keyPath('oauth-private.key');
            $publicPath = Passport::keyPath('oauth-public.key');

            if (is_file($privatePath) && is_file($publicPath)) {
                $invalidKeys = [];
                foreach ([$privatePath, $publicPath] as $path) {
                    if (! $this->hasValidPermissions($path)) {
                        $invalidKeys[] = basename($path);
                    }
                }

                if ($invalidKeys !== []) {
                    return [[
                        'code' => 'passport_keys_permissions',
                        'message' => 'Check permissions on '.implode(' and ', $invalidKeys).'. Set the PHP user as owner and use mode 600.',
                    ]];
                }

                $privateKey = file_get_contents($privatePath) ?: null;
                $publicKey = file_get_contents($publicPath) ?: null;
            }
        }

        if ($privateKey === null || $publicKey === null) {
            return [[
                'code' => 'passport_keys_missing',
                'message' => $environmentOnly
                    ? 'MCP OAuth requires both PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY.'
                    : 'MCP OAuth requires both PASSPORT_PRIVATE_KEY and PASSPORT_PUBLIC_KEY, or a complete Passport key pair in storage.',
            ]];
        }

        $private = openssl_pkey_get_private($privateKey);
        $public = openssl_pkey_get_public($publicKey);
        if ($private === false || $public === false) {
            return [[
                'code' => 'passport_keys_invalid',
                'message' => 'The configured Passport key pair is not valid PEM.',
            ]];
        }

        $privateDetails = openssl_pkey_get_details($private);
        $publicDetails = openssl_pkey_get_details($public);
        if (! is_array($privateDetails)
            || ! is_array($publicDetails)
            || ! hash_equals($privateDetails['key'], $publicDetails['key'])) {
            return [[
                'code' => 'passport_keys_mismatched',
                'message' => 'The configured Passport private and public keys do not belong to the same pair.',
            ]];
        }

        return [];
    }

    private function configuredKey(string $type): ?string
    {
        $configured = config("passport.{$type}_key");
        if (is_string($configured) && trim($configured) !== '') {
            return str_replace('\\n', "\n", $configured);
        }

        return null;
    }

    private function hasValidPermissions(string $path): bool
    {
        if (! is_readable($path)) {
            return false;
        }

        if (! Passport::$validateKeyPermissions || PHP_OS_FAMILY === 'Windows') {
            return true;
        }

        // Match League\OAuth2\Server\CryptKey for file-backed Passport keys.
        return in_array(fileperms($path) & 0777, [0400, 0440, 0600, 0640, 0660], true);
    }
}
