<?php

/** In-memory WordPress/WooCommerce stubs. No WordPress bootstrap, network or database access. */
define('WP_CLI', true);
class WP_CLI
{
    public static array $lines = [];

    public static function line(string $line): void
    {
        self::$lines[] = json_decode($line, true);
    }

    public static function error(string $message): void
    {
        throw new RuntimeException('fixture_setup_rejected');
    }
}
function home_url(string $path): string
{
    return 'https://maruderm.dev/';
}
function user_can(int $id, string $capability): bool
{
    return $id === 1;
}
function wp_http_validate_url(string $url): string|false
{
    return $GLOBALS['safe'] ? $url : false;
}
function wc_get_webhook(int $id): WC_Webhook
{
    return WC_Webhook::$records[$id];
}
class WC_Data_Store
{
    public static function load(string $type): self
    {
        return new self;
    }

    public function search_webhooks(array $args): array
    {
        return array_keys(WC_Webhook::$records);
    }
}
class WC_Webhook
{
    public static array $records = [];

    private array $data = ['id' => 0, 'status' => 'paused'];

    public function __call(string $name, array $args): mixed
    {
        if (str_starts_with($name, 'set_')) {
            $this->data[substr($name, 4)] = $args[0];

            return null;
        }

        return $this->data[substr($name, 4)] ?? null;
    }

    public function save(): void
    {
        if (! $this->data['id']) {
            $this->data['id'] = count(self::$records) + 1;
        } self::$records[$this->data['id']] = $this;
    }

    public function deliver_ping(): bool
    {
        return true;
    }
}
$source = dirname(__DIR__, 3).'/integrations/wordpress/register-order-webhooks.php';
$root = dirname(__DIR__, 2).'/storage/framework/testing/wp-webhook-registration';
@mkdir($root.'/integrations/wordpress', 0700, true);
@mkdir($root.'/tmp/order-sync', 0700, true);
copy($source, $root.'/integrations/wordpress/register-order-webhooks.php');
$plan = ['store' => 'https://maruderm.dev', 'delivery_url' => 'https://crm.maruderm.local/api/v1/webhooks/woocommerce/orders',
    'topics' => ['order.created', 'order.updated', 'order.deleted', 'order.restored'], 'user_id' => 1];
file_put_contents($root.'/tmp/order-sync/webhook-plan.json', json_encode($plan));
$code = 'HOOK-'.strtoupper(substr(hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES)), 0, 10));
$GLOBALS['safe'] = false;
$args = ['apply', $code];
try {
    require $root.'/integrations/wordpress/register-order-webhooks.php';
} catch (RuntimeException) {
}
if (WC_Webhook::$records !== []) {
    throw new RuntimeException('Unsafe callback created a webhook.');
}
$GLOBALS['safe'] = true;
$args = [];
require $root.'/integrations/wordpress/register-order-webhooks.php';
if (WC_Webhook::$records !== [] || end(WP_CLI::$lines)['confirmation'] !== $code) {
    throw new RuntimeException('Dry run changed data or code.');
}
echo "Webhook registration dry-run and URL-safety guards passed.\n";
