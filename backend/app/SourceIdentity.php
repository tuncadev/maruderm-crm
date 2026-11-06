<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** Stable instance/account namespace. Staff teams are never tenants. No request-selected instance is accepted. */
class SourceIdentity
{
    public static function instance(): string
    {
        return hash('sha256', json_encode([config('app.crm_instance', 'maruderm'), config('database.default'), config('database.connections.'.config('database.default').'.database')]));
    }

    public static function account(array $row): string
    {
        return (string) ($row['origin'] ?? $row['source'] ?? 'unknown').':'.(string) ($row['account'] ?? 'default');
    }

    /** Hash persisted account identity and credentials, so replacement accounts never reuse old caches. */
    public static function integration(Model $item): string
    {
        $raw = $item->getRawOriginal();

        return hash('sha256', json_encode([self::instance(), $item::class, $item->getKey(), $raw['revision'] ?? 0,
            array_intersect_key($raw, array_flip(['api_key', 'consumer_key', 'consumer_secret', 'username', 'password', 'credentials']))]));
    }
}
