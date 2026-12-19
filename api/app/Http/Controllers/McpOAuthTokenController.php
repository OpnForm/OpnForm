<?php

namespace App\Http\Controllers;

use Laravel\Passport\Exceptions\OAuthServerException as PassportException;
use Laravel\Passport\Http\Controllers\AccessTokenController;
use League\OAuth2\Server\Exception\OAuthServerException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\HttpFoundation\Response;

final class McpOAuthTokenController extends AccessTokenController
{
    public function issueToken(ServerRequestInterface $psrRequest, ResponseInterface $psrResponse): Response
    {
        try {
            return parent::issueToken($psrRequest, $psrResponse);
        } catch (PassportException $exception) {
            $error = $exception->getPrevious();
            $grant = $psrRequest->getParsedBody()['grant_type'] ?? null;

            // Keep the existing reauthentication signal for revoked or expired refresh tokens.
            if ($grant === 'refresh_token' && $error instanceof OAuthServerException && $error->getErrorType() === 'invalid_grant') {
                return $exception->getResponse()->setStatusCode(401);
            }

            // League 9 reclassified revoked authorization codes. Keep the existing public error.
            if ($grant === 'authorization_code' && $error instanceof OAuthServerException
                && $error->getHint() === 'Authorization code has been revoked') {
                throw new PassportException(OAuthServerException::invalidRequest('code', $error->getHint()));
            }

            throw $exception;
        }
    }
}
