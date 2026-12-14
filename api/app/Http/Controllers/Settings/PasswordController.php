<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Rules\MaxPasswordLength;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\JsonResponse;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     *
     * @return JsonResponse
     */
    public function update(Request $request): JsonResponse
    {
        $this->validate($request, [
            'current_password' => 'required|string|max:1024',
            'password' => [
                'bail',
                'required',
                'string',
                new MaxPasswordLength(),
                'min:8', // Minimum password length
                'regex:/[A-Za-z]/', // Include letters
                'regex:/[0-9]/', // Include numbers
                'regex:/[@$!%*#?&\-_+=.,:;<>^()[\]{}|~]/', // Include special characters (expanded set)
                'confirmed',
            ],
        ]);

        // Verify current password matches
        if (!Hash::check($request->current_password, $request->user()->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['The current password is incorrect.'],
            ]);
        }

        DB::transaction(function () use ($request): void {
            $user = $request->user();
            $user->update(['password' => bcrypt($request->password)]);
            Password::broker()->deleteToken($user);
        });

        return response()->json(null, 204);
    }
}
