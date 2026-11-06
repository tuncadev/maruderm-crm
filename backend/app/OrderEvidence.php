<?php

namespace App;

/** Existing owner-approved WooCommerce settlement rule shared by tables, reports and Overview. */
class OrderEvidence
{
    public static function wooPayment(array $order): string
    {
        $stage = OrderStatuses::describe((string) ($order['status'] ?? ''))['key'];

        return match (true) {
            $stage === 'refunded' => 'refunded',
            ! empty($order['date_paid_gmt']) || $stage === 'paid' => 'paid',
            $stage === 'completed' && OrderTimeline::settlesOnCompletion(OrderTimeline::wooPaymentType($order)) => 'paid',
            default => 'unrecorded',
        };
    }
}
