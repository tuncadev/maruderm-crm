<?php

namespace App;

use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class PublicDocumentCheck
{
    public static function validUrl(string $url): bool
    {
        $p = parse_url($url);
        $host = is_array($p) ? trim($p['host'] ?? '', '[]') : '';
        $validHost = filter_var($host, FILTER_VALIDATE_IP) || preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/i', $host);

        return $p !== false && $validHost && ($p['scheme'] ?? '') === 'https' && ! empty($p['host'])
            && ! isset($p['user']) && ! isset($p['pass']) && ! isset($p['fragment'])
            && (! isset($p['port']) || $p['port'] === 443) && strlen($url) <= 2000
            && ! preg_match('/[\x00-\x20\x7f]/', $url);
    }

    /** No credentials, cookies or response body; each redirect is validated and DNS-pinned anew. */
    public function check(string $url): array
    {
        for ($hop = 0; $hop < 4; $hop++) {
            if (! self::validUrl($url)) {
                return $this->result('blocked', null);
            }
            $host = strtolower(trim(parse_url($url, PHP_URL_HOST), '[]'));
            if (! filter_var($host, FILTER_VALIDATE_IP) && preg_match('/^(?:0x[0-9a-f]+|[0-9]+)(?:\.(?:0x[0-9a-f]+|[0-9]+))*$/i', $host)) {
                return $this->result('blocked', null);
            }
            $addresses = $this->addresses($host);
            if (! $addresses) {
                return $this->result('unreachable', null);
            }
            if (count(array_filter($addresses, fn ($ip) => ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)))) {
                return $this->result('blocked', null);
            }
            // Reject multicast and link/local forms not covered by every PHP filter version.
            foreach ($addresses as $ip) {
                if (str_starts_with($ip, '224.') || (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && (int) explode('.', $ip)[0] >= 224)
                    || str_starts_with(strtolower($ip), 'ff') || str_starts_with(strtolower($ip), '::ffff:')) {
                    return $this->result('blocked', null);
                }
            }
            $address = $addresses[0];
            $pin = $host.':443:'.(str_contains($address, ':') ? '['.$address.']' : $address);
            $observed = null;
            try {
                $response = Http::withHeaders(['Accept' => 'text/html,application/json,*/*', 'User-Agent' => 'Maruderm-Documentation-Check/1.0'])
                    ->connectTimeout(3)->timeout(6)->withOptions([
                        'proxy' => '', 'allow_redirects' => false, 'curl' => [CURLOPT_RESOLVE => [$pin]],
                        'on_headers' => function ($response) use (&$observed): void {
                            $observed = ['status' => $response->getStatusCode(), 'location' => $response->getHeaderLine('Location')];
                            throw new RuntimeException('document_headers_received');
                        },
                    ])->get($url);
                // HTTP fakes do not run Guzzle on_headers; production stops before downloading the body.
                $observed ??= ['status' => $response->status(), 'location' => $response->header('Location')];
            } catch (Throwable) {
                if ($observed === null) {
                    return $this->result('unreachable', null);
                }
            }
            $status = $observed['status'];
            if ($status >= 300 && $status < 400 && $observed['location']) {
                try {
                    $url = (string) UriResolver::resolve(new Uri($url), new Uri($observed['location']));
                } catch (Throwable) {
                    return $this->result('blocked', $status);
                }

                continue;
            }

            return $this->result($status === 200 ? 'available' : ($status === 404 ? 'not_found' : (in_array($status, [401, 403], true) ? 'restricted' : 'http_error')), $status);
        }

        return $this->result('redirect_limit', null);
    }

    protected function addresses(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);
        $ips = [];
        foreach ($records ?: [] as $row) {
            if (isset($row['ip'])) {
                $ips[] = $row['ip'];
            }
        }
        foreach ($records ?: [] as $row) {
            if (isset($row['ipv6'])) {
                $ips[] = $row['ipv6'];
            }
        }

        return array_values(array_unique($ips));
    }

    private function result(string $status, ?int $http): array
    {
        return ['status' => $status, 'httpStatus' => $http, 'checkedAt' => now()->toIso8601String()];
    }
}
