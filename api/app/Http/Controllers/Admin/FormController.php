<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Service\Admin\AdminForms;
use Illuminate\Http\JsonResponse;

class FormController extends Controller
{
    public function getDeletedForms(User $user): JsonResponse
    {
        return app(AdminForms::class)->getDeletedForms($user);
    }

    public function restoreDeletedForm(\Illuminate\Http\Request $request): JsonResponse
    {
        return app(AdminForms::class)->restoreDeletedForm($request->route('slug') ?? $request->string('slug')->toString());
    }

}
