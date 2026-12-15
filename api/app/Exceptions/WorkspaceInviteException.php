<?php

namespace App\Exceptions;

use Illuminate\Http\Exceptions\HttpResponseException;

class WorkspaceInviteException extends HttpResponseException
{
    public const string INVALID = 'invite_invalid';
    public const string EXPIRED = 'invite_expired';

    public function __construct(string $reason)
    {
        parent::__construct(response()->json([
            'error' => $reason,
            'message' => trans('auth.' . $reason),
        ], 400));
    }
}
