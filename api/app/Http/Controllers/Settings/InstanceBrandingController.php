<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateInstanceBrandingRequest;
use App\Service\Branding\InstanceBranding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class InstanceBrandingController extends Controller
{
    public function show(Request $request, InstanceBranding $branding): JsonResponse
    {
        abort_unless($request->user()->admin, 403);

        return response()->json([
            'available' => $branding->available(),
            'settings' => $branding->effective(),
        ]);
    }

    public function update(UpdateInstanceBrandingRequest $request, InstanceBranding $branding): JsonResponse
    {
        $branding->save($request->validated());

        return $this->show($request, $branding);
    }
}
