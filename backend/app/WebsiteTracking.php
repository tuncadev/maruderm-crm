<?php

namespace App;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** The backend is the only consumer of the dedicated WordPress analytics credential. */
class WebsiteTracking
{
    private const HEATMAP_ROUTE = '/maruderm/v1/analytics/heatmap';

    private const REPORT_ROUTE = '/maruderm/v1/analytics/website-report';

    private const SUMMARY = ['sessions', 'pageViews', 'engaged', 'tagged', 'productViews', 'addToCart', 'checkoutStarted', 'checkoutCompleted'];

    private const TABLES = [
        'channels' => [['source' => 191, 'medium' => 80], ['sessions', 'checkoutStarted'], 50],
        'landingPages' => [['path' => 255], ['sessions', 'addToCart', 'checkoutStarted'], 50],
        'campaigns' => [['source' => 80, 'medium' => 80, 'campaign' => 160, 'campaignId' => 80, 'adId' => 80], ['sessions', 'checkoutStarted', 'checkoutCompleted'], 50],
    ];

    public function get(string $from, string $to): array
    {
        $url = (string) config('services.website_visits.url');
        $key = (string) config('services.website_visits.key');
        if ($url === '' || $key === '') {
            return ['state' => 'not_configured'];
        }

        $endpoint = $this->endpoint($url);
        if ($endpoint === null) {
            return ['state' => 'unavailable'];
        }
        [$url, $params] = $endpoint;
        $identity = hash('sha256', $url.'|'.json_encode($params).'|'.$key);

        // WordPress retains recent events and caps reads at 90 days. Preserve the user's requested period without fabricating earlier traffic.
        $sourceFrom = max($from, CarbonImmutable::parse($to, 'Europe/Kyiv')->subDays(89)->toDateString());
        $result = Cache::remember("website-tracking.$identity.$sourceFrom.$to", 60, function () use ($url, $params, $key, $sourceFrom, $to): array {
            try {
                $response = Http::acceptJson()->withToken($key)->timeout(8)->connectTimeout(3)
                    ->withOptions(['allow_redirects' => false])->get($url, [...$params, 'from' => $sourceFrom, 'to' => $to]);
                if ($response->successful() && strlen($response->body()) <= 240000) {
                    return $this->readReport($response->json(), $sourceFrom, $to) ?? ['state' => 'unavailable'];
                }
            } catch (Throwable) {
                // Do not expose upstream failures, connection details, or credentials.
            }

            return ['state' => 'unavailable'];
        });

        if ($result['state'] === 'available' && $sourceFrom !== $from) {
            $result['from'] = $from;
            $result['partial'] = true;
            $result['availableFrom'] = max($sourceFrom, $result['availableFrom']);
        }

        return $result;
    }

    private function endpoint(string $url): ?array
    {
        $parts = parse_url($url);
        if (! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            return null;
        }
        $origin = 'https://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $params);
        if (isset($params['rest_route'])) {
            return $params['rest_route'] === self::HEATMAP_ROUTE
                ? [$origin.$path, ['rest_route' => self::REPORT_ROUTE]] : null;
        }

        $suffix = '/wp-json'.self::HEATMAP_ROUTE;
        $path = rtrim($path, '/');
        if (! str_ends_with($path, $suffix)) {
            return null;
        }

        return [$origin.substr($path, 0, -strlen($suffix)).'/wp-json'.self::REPORT_ROUTE, []];
    }

    private function readReport(mixed $input, string $from, string $to): ?array
    {
        if (! is_array($input) || ($input['timezone'] ?? '') !== 'Europe/Kyiv' || ($input['from'] ?? '') !== $from
            || ($input['to'] ?? '') !== $to || ! is_bool($input['partial'] ?? null)
            || ! $this->isDate($input['availableFrom'] ?? null)) {
            return null;
        }
        $summary = $this->fields($input['summary'] ?? null, [], self::SUMMARY);
        $daily = $this->table($input['daily'] ?? null, ['date' => 10], ['sessions', 'tagged'], 90);
        if ($summary === null || $daily === null) {
            return null;
        }
        $previous = '';
        foreach ($daily as $day) {
            if (! $this->isDate($day['date']) || $day['date'] < $from || $day['date'] > $to || $day['date'] <= $previous || $day['tagged'] > $day['sessions']) {
                return null;
            }
            $previous = $day['date'];
        }

        $result = [
            'state' => 'available', 'from' => $from, 'to' => $to, 'timezone' => 'Europe/Kyiv', 'partial' => $input['partial'],
            'availableFrom' => $input['availableFrom'], 'summary' => $summary, 'daily' => $daily,
        ];
        foreach (self::TABLES as $name => [$texts, $counts, $limit]) {
            $result[$name] = $this->table($input[$name] ?? null, $texts, $counts, $limit);
            if ($result[$name] === null) {
                return null;
            }
        }

        return $result;
    }

    private function table(mixed $input, array $texts, array $counts, int $limit): ?array
    {
        if (! is_array($input) || ! array_is_list($input) || count($input) > $limit) {
            return null;
        }
        $result = [];
        foreach ($input as $row) {
            $clean = $this->fields($row, $texts, $counts);
            if ($clean === null) {
                return null;
            }
            $result[] = $clean;
        }

        return $result;
    }

    private function fields(mixed $input, array $texts, array $counts): ?array
    {
        if (! is_array($input)) {
            return null;
        }
        $result = [];
        foreach ($texts as $key => $maximum) {
            $value = $input[$key] ?? null;
            if (! is_string($value) || mb_strlen($value) > $maximum || preg_match('/[\x00-\x1f\x7f]/', $value)) {
                return null;
            }
            $result[$key] = $value;
        }
        foreach ($counts as $key) {
            $value = $input[$key] ?? null;
            if (! is_int($value) || $value < 0) {
                return null;
            }
            $result[$key] = $value;
        }

        return $result;
    }

    private function isDate(mixed $value): bool
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) === 1
            && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4));
    }
}
