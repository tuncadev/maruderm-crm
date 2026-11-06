<?php

/** Isolated WordPress API stubs; never boots WordPress or connects to its database. */
define('ABSPATH', __DIR__.'/');
define('ECOMMERCE_CRM_KEY', str_repeat('x', 32));
$GLOBALS['bridge_hooks'] = [];
$GLOBALS['bridge_routes'] = [];
function add_action($hook, $callback)
{
    $GLOBALS['bridge_hooks'][] = $hook;
}
function add_filter($hook, $callback, $priority = 10)
{
    $GLOBALS['bridge_hooks'][] = $hook;
}
function register_rest_route($namespace, $path, $options)
{
    $GLOBALS['bridge_routes'][$namespace.$path] = $options;
}
function wp_unslash($value)
{
    return $value;
}
require __DIR__.'/../../../integrations/wordpress/ecommerce-crm-bridge.php';
Ecommerce_CRM_Bridge::routes();
if ($GLOBALS['bridge_hooks'] !== ['rest_api_init'] || array_keys($GLOBALS['bridge_routes']) !== ['ecommerce-crm/v1/site']) {
    throw new RuntimeException('Bridge registered a privilege hook or unexpected route.');
}
$_SERVER['HTTP_X_CRM_KEY'] = str_repeat('x', 32);
if (! Ecommerce_CRM_Bridge::authorized()) {
    throw new RuntimeException('Valid key rejected.');
}
$_SERVER['HTTP_X_CRM_KEY'] = 'incorrect';
if (Ecommerce_CRM_Bridge::authorized()) {
    throw new RuntimeException('Invalid key accepted.');
}
if (method_exists(Ecommerce_CRM_Bridge::class, 'authenticate')) {
    throw new RuntimeException('User impersonation is still present.');
}
echo "Branding-only bridge policy passed.\n";
