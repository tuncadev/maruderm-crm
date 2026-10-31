<?php

namespace App;

use App\Models\MarketplaceAccount;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Shared base for the single-account marketplaces EVA and Kasta (owner request 2026-10-31).
 * Credentials live encrypted in marketplace_accounts; the CRM only reads from these marketplaces.
 */
abstract class KeyMarketplace
{
    public const PROVIDERS = ['eva' => EvaSettings::class, 'kasta' => KastaSettings::class];

    protected const USER_AGENT = 'Maruderm-CRM/1.0 (+https://crm.maruderm.com.ua)';

    abstract public function provider(): string;

    /** Whether the account signs in with a username (EVA) or only a secret API key (Kasta). */
    abstract public function usesUsername(): bool;

    abstract public function endpoint(): string;

    abstract public function documentation(): string;

    /** @return array{status: string, checks: array<string, string>} */
    abstract public function test(MarketplaceAccount $item): array;

    public static function for(string $provider): self
    {
        return app(self::PROVIDERS[$provider]);
    }

    public function record(): MarketplaceAccount
    {
        return MarketplaceAccount::firstOrNew(['provider' => $this->provider()], ['revision' => 0, 'status' => 'not_tested']);
    }

    public function configured(MarketplaceAccount $item): bool
    {
        return $item->getRawOriginal('password') !== null && (! $this->usesUsername() || $item->getRawOriginal('username') !== null);
    }

    public function dto(MarketplaceAccount $item): array
    {
        try {
            $username = $item->username;
        } catch (DecryptException) {
            $username = null;
        }

        return ['provider' => $this->provider(), 'usesUsername' => $this->usesUsername(),
            'username' => $this->usesUsername() ? ($username ?? '') : '', 'hasSecret' => $item->getRawOriginal('password') !== null,
            'apiUrl' => $this->endpoint(), 'documentationUrl' => $this->documentation(),
            'status' => $item->status ?? 'not_tested', 'checks' => $item->checks ?? [],
            'checkedAt' => $item->checked_at?->toIso8601String(), 'revision' => (int) $item->revision];
    }

    protected function client(): PendingRequest
    {
        return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(15)
            ->withUserAgent(self::USER_AGENT)
            ->withOptions(['allow_redirects' => false, 'verify' => true]);
    }
}
