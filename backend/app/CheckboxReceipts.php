<?php

namespace App;

use App\Models\ServiceIntegration;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Read-only list of fiscal sale receipts from Checkbox (GET /receipts/search), normalised for order matching.
 * Owner request 2026-11-01. The cashier token and the receipts are cached per account revision; customer
 * contacts stay on the server and are only used to match orders.
 */
class CheckboxReceipts
{
    private const PAGE = 100;

    // Leave a day of headroom under Checkbox’s 90-day search limit.
    private const WINDOW_DAYS = 89;

    private const MAX = 2000;

    public function __construct(private CheckboxSettings $settings) {}

    public function configured(): bool
    {
        $item = ServiceIntegration::find('checkbox');

        return $item !== null && $this->settings->configured($item);
    }

    /** @return list<array{fiscalCode: string, total: float, date: CarbonImmutable, phones: list<string>, emails: list<string>, orderNumbers: list<string>, codes: list<string>}> */
    public function between(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $item = ServiceIntegration::find('checkbox');
        if (! $item || ! $this->settings->configured($item)) {
            return [];
        }
        $from = $from->utc();
        $to = $to->utc();
        $key = 'checkbox.receipts.'.SourceIdentity::integration($item).'.'.$from->format('YmdH').'.'.$to->format('YmdH');
        $cached = Cache::get($key);
        if (is_array($cached)) {
            return array_map(fn (array $receipt): array => [...$receipt, 'date' => CarbonImmutable::parse($receipt['date'])], $cached);
        }
        $credentials = $this->settings->credentials($item);
        $receipts = [];
        for ($start = $from; $start->lessThan($to); $start = $end) {
            $end = min($start->addDays(self::WINDOW_DAYS), $to);
            foreach ($this->readWindow($item, $credentials, $start, $end) as $receipt) {
                // Adjacent queries share an inclusive boundary; a receipt must only be matched once.
                $receipts['fiscal:'.$receipt['fiscalCode']] ??= $receipt;
            }
        }
        $receipts = array_values($receipts);
        Cache::put($key, array_map(fn (array $receipt): array => [...$receipt, 'date' => $receipt['date']->toIso8601String()], $receipts), now()->addMinutes(10));

        return $receipts;
    }

    private function readWindow(ServiceIntegration $item, array $credentials, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $receipts = [];
        for ($offset = 0; $offset < self::MAX; $offset += self::PAGE) {
            $page = $this->get($item, $credentials, '/receipts/search', ['from_date' => $from->toIso8601String(), 'to_date' => $to->toIso8601String(),
                'self_receipts' => 'false', 'desc' => 'false', 'limit' => self::PAGE, 'offset' => $offset]);
            $results = $page['results'] ?? null;
            if (! is_array($results)) {
                throw new RuntimeException('Checkbox receipt results are invalid.');
            }
            foreach ($results as $receipt) {
                if (is_array($receipt) && ($normal = self::normalise($receipt))) {
                    $receipts[] = $normal;
                }
            }
            if (count($results) < self::PAGE) {
                return $receipts;
            }
        }

        throw new RuntimeException('Receipt collection exceeds the safe limit.');
    }

    /** One sale receipt by its fiscal code (GET /receipts?fiscal_code=), or null when Checkbox has none. */
    public function find(string $fiscalCode): ?array
    {
        $item = ServiceIntegration::find('checkbox');
        if (! $item || ! $this->settings->configured($item)) {
            throw new RuntimeException('Checkbox is not configured.');
        }
        $page = $this->get($item, $this->settings->credentials($item), '/receipts', ['fiscal_code' => $fiscalCode, 'limit' => 1]);
        foreach ((array) ($page['results'] ?? []) as $receipt) {
            if (is_array($receipt) && ($receipt['fiscal_code'] ?? null) === $fiscalCode) {
                return self::normalise($receipt);
            }
        }

        return null;
    }

    /** Sale receipts only; test receipts are not fiscal. */
    public static function normalise(array $receipt): ?array
    {
        if (trim((string) ($receipt['fiscal_code'] ?? '')) === '' || ($receipt['type'] ?? 'SELL') !== 'SELL' || ($receipt['is_test'] ?? false) === true || ! is_numeric($receipt['total_sum'] ?? null)) {
            return null;
        }
        $date = $receipt['fiscal_date'] ?? $receipt['created_at'] ?? null;
        if (! is_string($date) || $date === '') {
            return null;
        }
        $delivery = is_array($receipt['delivery'] ?? null) ? $receipt['delivery'] : [];
        $emails = array_merge((array) ($delivery['email'] ?? []), (array) ($delivery['emails'] ?? []));
        $phones = array_merge((array) ($delivery['phone'] ?? []), (array) ($delivery['phones'] ?? []));
        $texts = [(string) ($receipt['order_id'] ?? ''), (string) ($receipt['barcode'] ?? '')];
        $codes = [];
        foreach ((array) ($receipt['goods'] ?? []) as $line) {
            $texts[] = (string) ($line['good']['name'] ?? '');
            // Product code and barcode; the store's SKUs are the products' barcodes. One-digit placeholder codes are ignored.
            foreach (['code', 'barcode'] as $field) {
                $code = trim((string) ($line['good'][$field] ?? ''));
                if (strlen($code) >= 4) {
                    $codes[] = $code;
                }
            }
        }

        return ['fiscalCode' => (string) ($receipt['fiscal_code'] ?? ''), 'total' => round(((float) $receipt['total_sum']) / 100, 2),
            'date' => CarbonImmutable::parse($date),
            'phones' => array_values(array_filter(array_map(fn ($phone): string => self::phone((string) $phone), $phones))),
            'emails' => array_values(array_filter(array_map(fn ($email): string => mb_strtolower(trim((string) $email)), $emails))),
            'orderNumbers' => self::orderNumbers($texts), 'codes' => array_values(array_unique($codes))];
    }

    /** Order numbers written in a receipt, e.g. "Order №: 6611", "Замовлення #6611" or a bare order_id. */
    public static function orderNumbers(array $texts): array
    {
        $numbers = [];
        foreach ($texts as $index => $text) {
            if ($index === 0 && preg_match('/^\d{2,}$/', trim($text))) {
                $numbers[] = trim($text);
            }
            if (preg_match_all('/(?:order|замовлення|заказ|№|#)\s*[:№#]?\s*№?\s*(\d{2,})/iu', $text, $matches)) {
                array_push($numbers, ...$matches[1]);
            }
        }

        return array_values(array_unique($numbers));
    }

    /** Last nine digits, the part shared by +380, 380 and 0-prefixed Ukrainian numbers. */
    public static function phone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return strlen($digits) >= 9 ? substr($digits, -9) : '';
    }

    private function get(ServiceIntegration $item, array $credentials, string $path, array $query): array
    {
        $key = 'checkbox.token.'.SourceIdentity::integration($item);
        $cached = Cache::get($key);
        if (is_string($cached)) {
            try {
                $response = $this->client()->withToken(Crypt::decryptString($cached))->get($this->settings->endpoint($credentials).$path, $query);
                if ($response->successful() && is_array($response->json())) {
                    return $response->json();
                }
            } catch (Throwable) {
                // Expired or unreadable token: sign in again below.
            }
            Cache::forget($key);
        }
        $token = $this->signIn($credentials);
        Cache::put($key, Crypt::encryptString($token), now()->addHours(6));
        $response = $this->client()->withToken($token)->get($this->settings->endpoint($credentials).$path, $query);
        if (! $response->successful() || ! is_array($response->json())) {
            throw new RuntimeException('Checkbox receipts unavailable.');
        }

        return $response->json();
    }

    private function signIn(array $credentials): string
    {
        $base = $this->settings->endpoint($credentials);
        $response = ($credentials['pin_code'] ?? '') !== ''
            ? $this->client()->withHeaders(['X-License-Key' => (string) $credentials['license_key']])->post($base.'/cashier/signinPinCode', ['pin_code' => (string) $credentials['pin_code']])
            : $this->client()->post($base.'/cashier/signin', ['login' => (string) ($credentials['login'] ?? ''), 'password' => (string) ($credentials['password'] ?? '')]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('Checkbox sign-in failed.');
        }

        return $token;
    }

    private function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(20)
            ->withHeaders(['X-Client-Name' => 'Maruderm CRM', 'X-Client-Version' => '1.0'])
            ->withOptions(['allow_redirects' => false, 'verify' => true]);
    }
}
