<?php

namespace App\Http\Controllers;

use App\RoleName;
use App\WebsiteTracking;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebsiteTrackingController
{
    public function __invoke(Request $request, WebsiteTracking $tracking): JsonResponse
    {
        abort_unless($request->user()->isRootAccount() || $request->user()->hasRole(RoleName::Administrator), 403);
        $today = CarbonImmutable::now('Europe/Kyiv')->toDateString();
        $range = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.$today],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from', 'before_or_equal:'.$today],
        ]);
        if (CarbonImmutable::parse($range['from'])->diffInDays(CarbonImmutable::parse($range['to'])) > 365) {
            return response()->json(['code' => 'range_too_long'], 422);
        }

        return response()->json($tracking->get($range['from'], $range['to']))->header('Cache-Control', 'private, no-store');
    }
}
