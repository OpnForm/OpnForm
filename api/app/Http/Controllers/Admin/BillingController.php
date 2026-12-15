<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use App\Service\Admin\AdminBilling;
use Illuminate\Http\JsonResponse;

class BillingController extends Controller
{
    public function __construct()
    {
        $this->middleware('moderator');
    }

    public function getCustomer(User $user): JsonResponse
    {
        return \App\Service\Admin\AdminStripe::withTimeout(fn (): JsonResponse => app(AdminBilling::class)->getCustomer($user));
    }

    public function updateCustomer(Request $request): JsonResponse
    {
        return \App\Service\Admin\AdminStripe::withTimeout(fn (): JsonResponse => app(AdminBilling::class)->updateCustomer($request));
    }

    public function getSubscriptions(User $user): JsonResponse
    {
        return \App\Service\Admin\AdminStripe::withTimeout(fn (): JsonResponse => app(AdminBilling::class)->getSubscriptions($user));
    }

    public function getPayments(User $user): JsonResponse
    {
        return \App\Service\Admin\AdminStripe::withTimeout(fn (): JsonResponse => app(AdminBilling::class)->getPayments($user));
    }

}
