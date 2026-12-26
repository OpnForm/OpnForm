<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UserBlockRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'user_id' => 'required',
            'reason' => 'required|string|max:1000'
        ];
    }
}
