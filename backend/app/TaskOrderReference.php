<?php

namespace App;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Throwable;

class TaskOrderReference
{
    public function __construct(private TaskAccess $access) {}

    /** Persist only the verified reference; task participation never grants commerce data access. */
    public function resolve(User $user, ?array $reference): ?array
    {
        if (! $reference) {
            return null;
        }
        abort_unless($this->access->administrator($user), 403);
        try {
            $order = match ($reference['source']) {
                'woocommerce' => app(WooCommerceOrders::class)->find((int) $reference['id']),
                'prom' => app(PromOrders::class)->find((int) ($reference['account'] ?? 0), (int) $reference['id']),
                'rozetka' => app(RozetkaOrders::class)->find((int) $reference['id']),
                'eva' => app(EvaOrders::class)->find($reference['id']),
                'kasta' => app(KastaOrders::class)->find($reference['id']),
            };
        } catch (Throwable) {
            abort(503, 'task_order_unavailable');
        }
        if (! $order) {
            throw ValidationException::withMessages(['order' => 'task_order_not_found']);
        }

        return ['id' => (string) $reference['id'], 'source' => $reference['source'], 'number' => (string) $order['number'],
            ...($reference['source'] === 'prom' ? ['account' => (int) $reference['account']] : [])];
    }
}
