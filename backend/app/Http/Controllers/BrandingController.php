<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class BrandingController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $url = config('services.wordpress.branding_url');

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            return response()->json(['code' => 'branding_unavailable'], 503);
        }

        try {
            $branding = Cache::remember('wordpress.branding.'.sha1($url), 60, function () use ($url): array {
                $data = Http::acceptJson()->connectTimeout(2)->timeout(5)
                    ->withOptions(['allow_redirects' => false])
                    ->get($url)->throw()->json();

                if (! is_array($data) || ! is_string($data['name'] ?? null) || trim($data['name']) === '') {
                    throw new RuntimeException('Invalid branding response.');
                }

                $logo = $data['logoUrl'] ?? null;

                return [
                    'name' => trim(strip_tags($data['name'])),
                    'logoUrl' => is_string($logo) && filter_var($logo, FILTER_VALIDATE_URL)
                        && str_starts_with($logo, 'https://') ? $logo : null,
                ];
            });
        } catch (Throwable) {
            return response()->json(['code' => 'branding_unavailable'], 503);
        }

        return response()->json($branding)->header('Cache-Control', 'no-store');
    }
}
