<?php

namespace App\Http\Controllers;

use App\CrmDeployment;
use App\SourceIdentity;
use App\WooCommerceClient;
use App\WordPressBridge;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class BrandingController extends Controller
{
    public function __invoke(WordPressBridge $bridge): JsonResponse
    {
        if (! CrmDeployment::isMaruderm()) {
            $name = trim(strip_tags((string) config('crm-deployment.standalone_brand_name')));
            $logo = config('crm-deployment.standalone_brand_logo');

            return $name === ''
                ? response()->json(['code' => 'branding_unavailable'], 503)
                : response()->json(['name' => $name, 'logoUrl' => self::httpsLogo($logo)])->header('Cache-Control', 'no-store');
        }

        $url = config('services.wordpress.branding_url');
        $legacy = is_string($url) && str_starts_with($url, 'https://') ? $url : null;
        $store = $bridge->credentials()['url'];
        $store = WooCommerceClient::validUrl($store) ? rtrim((string) $store, '/') : null;

        // Keyed bridge first, then the legacy branding endpoint, then the store's public WordPress REST index,
        // so the store name (and site logo or icon) shows even where the CRM plugins are not installed.
        $sources = array_filter([
            'bridge' => $bridge->configured() ? fn (): mixed => $bridge->get('/ecommerce-crm/v1/site') : null,
            'legacy' => $legacy ? fn (): mixed => $this->fetch($legacy) : null,
            'public' => $store ? fn (): mixed => $this->publicSite($store) : null,
        ]);
        if ($sources === []) {
            return response()->json(['code' => 'branding_unavailable'], 503);
        }

        try {
            $branding = Cache::remember('wordpress.branding.'.sha1(json_encode([SourceIdentity::instance(), array_keys($sources), $legacy, $store])), 60, function () use ($sources): array {
                foreach ($sources as $source) {
                    try {
                        $data = $source();
                    } catch (Throwable) {
                        continue;
                    }
                    if (is_array($data) && is_string($data['name'] ?? null) && trim(strip_tags($data['name'])) !== '') {
                        $logo = $data['logoUrl'] ?? null;

                        return [
                            'name' => trim(strip_tags($data['name'])),
                            'logoUrl' => self::httpsLogo($logo),
                        ];
                    }
                }
                throw new RuntimeException('No branding source answered.');
            });
        } catch (Throwable) {
            return response()->json(['code' => 'branding_unavailable'], 503);
        }

        return response()->json($branding)->header('Cache-Control', 'no-store');
    }

    private function fetch(string $url): mixed
    {
        return Http::acceptJson()->connectTimeout(2)->timeout(5)
            ->withOptions(['allow_redirects' => false])->get($url)->throw()->json();
    }

    /**
     * Public WordPress REST index: site name, plus the storefront header logo, else the custom logo,
     * else the site icon (the favicon) as a last resort.
     */
    private function publicSite(string $store): array
    {
        $site = $this->fetch($store.'/wp-json/');
        if (! is_array($site)) {
            throw new RuntimeException('Invalid WordPress index.');
        }
        $logo = $this->storefrontLogo($store);
        if ($logo === null && is_int($site['site_logo'] ?? null) && $site['site_logo'] > 0) {
            try {
                $media = $this->fetch($store.'/wp-json/wp/v2/media/'.$site['site_logo']);
                $logo = is_array($media) ? ($media['source_url'] ?? null) : null;
            } catch (Throwable) {
                $logo = null;
            }
        }

        return ['name' => $site['name'] ?? null, 'logoUrl' => $logo ?? ($site['site_icon_url'] ?? null)];
    }

    /** The headless storefront's public header logo (theme "logo" setting) from its WPGraphQL site chrome. */
    private function storefrontLogo(string $store): ?string
    {
        $field = config('crm-deployment.maruderm.branding_graphql_field');
        try {
            $logo = Http::acceptJson()->connectTimeout(2)->timeout(5)->withOptions(['allow_redirects' => false])
                ->post($store.'/graphql', ['query' => '{ '.$field.' { logoUrl } }'])
                ->throw()->json('data.'.$field.'.logoUrl');
        } catch (Throwable) {
            return null;
        }

        return self::httpsLogo($logo);
    }

    private static function httpsLogo(mixed $logo): ?string
    {
        return is_string($logo) && filter_var($logo, FILTER_VALIDATE_URL) && str_starts_with($logo, 'https://') ? $logo : null;
    }
}
