<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;

/**
 * A submission came in after the form reached its maximum number of submissions, e.g. two
 * respondents submitting the last place at the same time.
 */
class MaxSubmissionsReachedException extends Exception
{
    public function __construct()
    {
        parent::__construct('This form has reached its maximum number of submissions.');
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 403);
    }
}
