<?php

namespace App\Http\Controllers\Content;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\JsonResponse;

class FontsController extends Controller
{
    public function index(Request $request): JsonResponse|array
    {
        if (!config('services.google.fonts_api_key')) {
            return response()->json([]);
        }

        return Cache::remember('google_fonts', 60 * 60, function (): JsonResponse|array {
            $url = "https://www.googleapis.com/webfonts/v1/webfonts?sort=popularity&key=" . config('services.google.fonts_api_key');
            $response = Http::get($url);
            if ($response->successful()) {
                $fonts = collect($response->json()['items'])->filter(function ($font): bool {
                    return !in_array($font['category'], ['monospace']);
                })->map(function ($font): string {
                    return $font['family'];
                })->toArray();
                return response()->json($fonts);
            }

            return [];
        });
    }
}
