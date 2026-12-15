<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\Response;

class EmailTakenException extends Exception
{
    /**
     * Render the exception as an HTTP response.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function render($request): Response
    {
        return response()->view('oauth.emailTaken', [], 400);
    }
}
