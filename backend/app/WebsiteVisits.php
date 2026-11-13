<?php

namespace App;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/** Aggregate-only reader, separate from WordPress branding and WooCommerce credentials. */
class WebsiteVisits
{
    public function get(string $from, string $to): array
    {
        $url = (string) config('services.website_visits.url');
        $key = (string) config('services.website_visits.key');
        if ($url === '' || $key === '') {
            return ['state' => 'not_configured'];
        }
        if (parse_url($url, PHP_URL_SCHEME) !== 'https' || parse_url($url, PHP_URL_USER) || parse_url($url, PHP_URL_PASS) || parse_url($url, PHP_URL_FRAGMENT)) {
            return ['state' => 'unavailable'];
        }
        $identity = hash('sha256', $url.'|'.$key);

        return Cache::remember("website-visits.$identity.$from.$to", 60, function () use ($url, $key, $from, $to): array {
            try {
                parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
                $response = Http::acceptJson()->withToken($key)->timeout(8)->connectTimeout(3)
                    ->withOptions(['allow_redirects' => false])->get($url, [...$query, 'from' => $from, 'to' => $to]);
                if (! $response->successful() || strlen($response->body()) > 100000) {
                    return ['state' => 'unavailable'];
                }
                $data = $response->json();
                if (! is_array($data) || ($data['from'] ?? '') !== $from || ($data['to'] ?? '') !== $to
                    || ($data['timezone'] ?? '') !== 'Europe/Kyiv' || ($data['metric'] ?? '') !== 'recorded_sessions'
                    || ! is_bool($data['partial'] ?? null) || ! is_string($data['availableFrom'] ?? null)
                    || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $data['availableFrom'])
                    || ! is_array($data['cells'] ?? null) || ! array_is_list($data['cells']) || count($data['cells']) !== 7) {
                    return ['state' => 'unavailable'];
                }
                foreach ($data['cells'] as $row) {
                    if (! is_array($row) || ! array_is_list($row) || count($row) !== 24) {
                        return ['state' => 'unavailable'];
                    }
                    foreach ($row as $visits) {
                        if (! is_int($visits) || $visits < 0) {
                            return ['state' => 'unavailable'];
                        }
                    }
                }

                return ['state' => 'available', 'cells' => $data['cells'], 'partial' => $data['partial'], 'availableFrom' => $data['availableFrom']];
            } catch (Throwable) {
                return ['state' => 'unavailable'];
            }
        });
    }
}
