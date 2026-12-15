<?php

namespace App\Support\Mcp;

use Illuminate\Support\Facades\Route;

final class McpOAuthChallenge
{
    public static function header(?string $error = null): string
    {
        $challenge = 'Bearer realm="mcp"';

        if (Route::has('mcp.oauth.protected-resource.nested')) {
            $metadata = route('mcp.oauth.protected-resource.nested', ['path' => 'mcp']);
            $challenge .= ', resource_metadata="'.$metadata.'", scope="mcp:use"';
        }

        return $error === null ? $challenge : $challenge.', error="'.$error.'"';
    }

    public static function forAccountLinking(): string
    {
        return self::header('insufficient_scope').', error_description="Connect your OpnForm account to continue"';
    }
}
