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

    private const ORDER_ROUTE = '/maruderm/v1/analytics/website-order-report';

    private const SITES = ['facebook', 'instagram', 'messenger', 'audience_network', 'tiktok', 'youtube', 'pinterest', 'linkedin', 'telegram', 'x', 'snapchat', 'threads', 'whatsapp', 'reddit'];

    private const SUMMARY = ['sessions', 'pageViews', 'engaged', 'tagged', 'productViews', 'addToCart', 'checkoutStarted', 'checkoutCompleted'];

    private const CAMPAIGN_DETAIL_COUNTS = ['pageViews', 'onePage', 'twoPages', 'threePlusPages', 'bounces', 'productViews', 'addToCart'];

    private const TABLES = [
        'channels' => [['source' => 191, 'medium' => 80], ['sessions', 'checkoutStarted', 'checkoutCompleted'], 50],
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

        $orderEndpoint = $this->endpoint($url, self::ORDER_ROUTE);
        $endpoint = $this->endpoint($url, self::REPORT_ROUTE);
        if ($endpoint === null) {
            return ['state' => 'unavailable'];
        }
        [$url, $params] = $endpoint;
        $identity = hash('sha256', $url.'|'.json_encode($params).'|'.$key);

        // WordPress retains recent events and caps reads at 90 days. Preserve the user's requested period without fabricating earlier traffic.
        $sourceFrom = max($from, CarbonImmutable::parse($to, 'Europe/Kyiv')->subDays(89)->toDateString());
        $result = Cache::remember("website-tracking.v3.$identity.$sourceFrom.$to", 60, function () use ($url, $params, $key, $sourceFrom, $to): array {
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

        if ($result['state'] === 'available' && $orderEndpoint !== null) {
            $result['orderStats'] = $this->readOrders($orderEndpoint, $key, $from, $to);
        }

        return $result;
    }

    private function endpoint(string $url, string $route): ?array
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
                ? [$origin.$path, ['rest_route' => $route]] : null;
        }

        $suffix = '/wp-json'.self::HEATMAP_ROUTE;
        $path = rtrim($path, '/');
        if (! str_ends_with($path, $suffix)) {
            return null;
        }

        return [$origin.substr($path, 0, -strlen($suffix)).'/wp-json'.$route, []];
    }

    private function readOrders(array $endpoint, string $key, string $from, string $to): array
    {
        [$url, $params] = $endpoint;
        $identity = hash('sha256', $url.'|'.json_encode($params).'|'.$key);

        return Cache::remember("website-orders.$identity.$from.$to", 60, function () use ($url, $params, $key, $from, $to): array {
            try {
                $response = Http::acceptJson()->withToken($key)->timeout(8)->connectTimeout(3)
                    ->withOptions(['allow_redirects' => false])->get($url, [...$params, 'from' => $from, 'to' => $to]);
                if ($response->successful() && strlen($response->body()) <= 16000) {
                    return $this->readOrderReport($response->json(), $from, $to) ?? ['state' => 'unavailable'];
                }
            } catch (Throwable) {
                // Keep the traffic report available if WooCommerce aggregate reads fail.
            }

            return ['state' => 'unavailable'];
        });
    }

    private function readOrderReport(mixed $input, string $from, string $to): ?array
    {
        if (! is_array($input) || ($input['state'] ?? '') !== 'available' || ($input['timezone'] ?? '') !== 'Europe/Kyiv'
            || ($input['from'] ?? '') !== $from || ($input['to'] ?? '') !== $to || ! is_array($input['buyers'] ?? null)) {
            return null;
        }
        $buyers = [];
        $buckets = ['guest', 'accountLinked', 'unknown'];
        if (array_key_exists('signedIn', $input['buyers'])) {
            $buckets[] = 'signedIn';
        }
        foreach ($buckets as $bucket) {
            $stats = $this->fields($input['buyers'][$bucket] ?? null, [], ['orders', 'completed']);
            if ($stats === null || $stats['completed'] > $stats['orders']) {
                return null;
            }
            $buyers[$bucket] = $stats;
        }
        $socials = $this->socialRows($input['socials'] ?? null, ['orders', 'completed']);
        $attribution = $this->fields($input['attribution'] ?? null, [], ['attributedOrders', 'unattributedOrders']);
        if ($attribution === null || $socials === null) {
            return null;
        }
        foreach ($socials as $row) {
            if ($row['completed'] > $row['orders']) {
                return null;
            }
        }

        return ['state' => 'available', 'buyers' => $buyers, 'socials' => $socials, 'attribution' => $attribution];
    }

    private function socialRows(mixed $input, array $counts): ?array
    {
        $rows = $this->table($input, ['site' => 24], $counts, count(self::SITES));
        if ($rows === null) {
            return null;
        }
        $sites = array_column($rows, 'site');

        return array_diff($sites, self::SITES) === [] && count(array_unique($sites)) === count($sites) ? $rows : null;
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
        $socials = $this->socialRows($input['socials'] ?? null, ['sessions']);
        if ($summary === null || $daily === null || $socials === null) {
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
            'availableFrom' => $input['availableFrom'], 'summary' => $summary, 'daily' => $daily, 'socials' => $socials,
        ];
        foreach (self::TABLES as $name => [$texts, $counts, $limit]) {
            $result[$name] = $this->table($input[$name] ?? null, $texts, $counts, $limit);
            if ($result[$name] === null) {
                return null;
            }
        }

        foreach ($result['campaigns'] as $index => &$row) {
            $details = $this->campaignDetails($input['campaigns'][$index]['details'] ?? null, $row['sessions']);
            if ($details !== null) {
                $row['details'] = $details;
            }
        }
        unset($row);

        return $result;
    }

    private function campaignDetails(mixed $input, int $sessions): ?array
    {
        $details = $this->fields($input, [], self::CAMPAIGN_DETAIL_COUNTS);
        if ($details === null || $sessions === 0 || $details['pageViews'] < $sessions
            || $sessions !== $details['onePage'] + $details['twoPages'] + $details['threePlusPages']
            || $details['bounces'] > $details['onePage'] || $details['productViews'] > $sessions
            || $details['addToCart'] > $sessions) {
            return null;
        }
        foreach (['landingPages' => $sessions, 'nextPages' => $sessions - $details['onePage']] as $kind => $limit) {
            $paths = $this->table($input[$kind] ?? null, ['path' => 255], ['sessions'], 5);
            if ($paths === null || array_sum(array_column($paths, 'sessions')) > $limit) {
                return null;
            }
            foreach ($paths as $row) {
                if ($row['sessions'] < 1 || ! $this->isCampaignPath($row['path'])) {
                    return null;
                }
            }
            $details[$kind] = $paths;
        }

        return $details;
    }

    private function isCampaignPath(string $path): bool
    {
        if (in_array($path, ['(other)', '/', '/ru', '/ru/'], true)
            || preg_match('~^(?:/ru)?/(?:account|cart|checkout|shop-checkout|login)$~D', $path)) {
            return true;
        }

        $decoded = rawurldecode($path);

        return preg_match('~^(?:/ru)?/(?:catalog|tovar)(?:/[\p{L}\p{N}._-]+)*/?$~uD', $decoded) === 1
            && preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $decoded) !== 1 && stripos($path, '%2f') === false;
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
