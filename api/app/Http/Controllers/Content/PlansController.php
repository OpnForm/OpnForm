<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\JsonResponse;

class PlansController extends Controller
{
    public function index(): JsonResponse
    {
        $plans = Cache::remember('plans_catalog', 3600, function (): array {
            return [
                'tiers' => config('plans.tiers', []),
            ];
        });

        return response()->json($plans);
    }
}
