<?php

/** Run only through WP-CLI against the approved local site. Default mode is a read-only plan. */
if (! defined('WP_CLI') || ! WP_CLI || ! class_exists('WC_Webhook')) {
    throw new RuntimeException('WP-CLI with WooCommerce is required.');
}

try {
    $path = dirname(__DIR__, 2).'/tmp/order-sync/webhook-plan.json';
    $plan = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    if (rtrim(home_url('/'), '/') !== $plan['store'] || $plan['store'] !== 'https://maruderm.dev'
        || $plan['delivery_url'] !== 'https://crm.maruderm.local/api/v1/webhooks/woocommerce/orders'
        || $plan['topics'] !== ['order.created', 'order.updated', 'order.deleted', 'order.restored']
        || ! user_can($plan['user_id'], 'manage_woocommerce')) {
        throw new RuntimeException('Webhook target or user changed.');
    }
    $encoded = json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $code = 'HOOK-'.strtoupper(substr(hash('sha256', $encoded), 0, 10));
    $apply = ($args[0] ?? '') === 'apply';
    if ($apply && ! hash_equals($code, (string) ($args[1] ?? ''))) {
        throw new RuntimeException('Explicit webhook confirmation is required.');
    }
    $existing = WC_Data_Store::load('webhook')->search_webhooks(['limit' => -1, 'search' => 'CRM order mirror '.$code]);
    $byTopic = [];
    foreach ($existing as $id) {
        $hook = wc_get_webhook($id);
        if ($hook->get_delivery_url() !== $plan['delivery_url'] || isset($byTopic[$hook->get_topic()])) {
            throw new RuntimeException('Existing webhook conflict.');
        }
        $byTopic[$hook->get_topic()] = $hook;
    }
    $deliverySafe = wp_http_validate_url($plan['delivery_url']) !== false;
    if (! $apply) {
        WP_CLI::line(json_encode(['confirmation' => $code, 'store' => $plan['store'], 'delivery_url' => $plan['delivery_url'],
            'topics' => $plan['topics'], 'user_id' => $plan['user_id'], 'existing_count' => count($byTopic), 'delivery_url_allowed' => $deliverySafe, 'mode' => 'dry-run']));

        return;
    }
    if (! $deliverySafe) {
        throw new RuntimeException('WordPress URL safety rejects this callback; no bypass authorized.');
    }
    // Secret is provided only over stdin after per-action approval; never in arguments, output or source control.
    $input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
    if (! preg_match('/^[a-f0-9]{64}$/D', (string) ($input['secret'] ?? ''))) {
        throw new RuntimeException('Approved shared secret is required.');
    }
    $receipt = [];
    foreach ($plan['topics'] as $topic) {
        $hook = $byTopic[$topic] ?? new WC_Webhook;
        if ($hook->get_id() && (! hash_equals($hook->get_secret(), $input['secret']) || $hook->get_user_id() !== $plan['user_id'])) {
            throw new RuntimeException('Existing webhook credentials differ; no replacement authorized.');
        }
        if (! $hook->get_id()) {
            $hook->set_name('CRM order mirror '.$code.' '.$topic);
            $hook->set_topic($topic);
            $hook->set_delivery_url($plan['delivery_url']);
            $hook->set_secret($input['secret']);
            $hook->set_user_id($plan['user_id']);
            $hook->set_api_version('wp_api_v3');
            $hook->set_status('paused');
            $hook->save();
        }
        $receipt[$topic] = ['id' => $hook->get_id(), 'topic' => $topic, 'status' => $hook->get_status()];
        if ($hook->get_status() !== 'active') {
            $ping = $hook->deliver_ping();
            if ($ping !== true) {
                throw new RuntimeException('Endpoint ping failed; new webhook remains paused.');
            }
            $hook->set_status('active');
            $hook->save();
        }
        $receipt[$topic] = ['id' => $hook->get_id(), 'topic' => $topic, 'status' => $hook->get_status()];
    }
    WP_CLI::line(json_encode(['status' => 'registered', 'webhooks' => array_values($receipt)]));
} catch (Throwable) {
    WP_CLI::line(json_encode(['status' => 'incomplete', 'webhooks' => array_values($receipt ?? [])]));
    WP_CLI::error('Webhook setup did not complete. Inspect the sanitized plan and existing webhook statuses; no orders or API grants were changed.');
}
