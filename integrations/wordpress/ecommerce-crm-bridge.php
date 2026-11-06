<?php

/**
 * Plugin Name: Ecommerce CRM Bridge
 * Description: Key-protected site branding for the independent CRM; no WordPress user impersonation.
 *
 * The CRM key authorizes only GET /ecommerce-crm/v1/site. Other routes keep normal authentication.
 * The key comes from the ECOMMERCE_CRM_KEY constant, environment variable or the site's .env file.
 */
defined('ABSPATH') || exit;

final class Ecommerce_CRM_Bridge
{
    private const HEADER = 'HTTP_X_CRM_KEY';

    private const MIN_KEY_LENGTH = 32;

    public static function register(): void
    {
        add_action('rest_api_init', [self::class, 'routes']);
    }

    public static function routes(): void
    {
        register_rest_route('ecommerce-crm/v1', '/site', [
            'methods' => 'GET',
            'permission_callback' => [self::class, 'authorized'],
            'callback' => [self::class, 'site'],
        ]);
    }

    public static function authorized(): bool
    {
        $key = self::key();
        $sent = isset($_SERVER[self::HEADER]) ? (string) wp_unslash($_SERVER[self::HEADER]) : '';

        return $key !== '' && $sent !== '' && hash_equals($key, $sent);
    }

    public static function site(): WP_REST_Response
    {
        $logo = wp_get_attachment_image_url((int) get_theme_mod('custom_logo'), 'full');

        if (! $logo) {
            $theme_logo = get_theme_mod('logo');
            $logo = is_numeric($theme_logo)
                ? wp_get_attachment_image_url((int) $theme_logo, 'full')
                : (is_string($theme_logo) ? $theme_logo : '');
        }

        return new WP_REST_Response([
            'name' => wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
            'description' => wp_specialchars_decode(get_bloginfo('description'), ENT_QUOTES),
            'url' => home_url('/'),
            'logoUrl' => $logo ? esc_url_raw(set_url_scheme($logo, 'https'), ['https']) : null,
            'iconUrl' => get_site_icon_url(512) ?: null,
            'language' => get_bloginfo('language'),
            'timezone' => wp_timezone_string(),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : null,
        ]);
    }

    private static function key(): string
    {
        static $key = null;

        if ($key === null) {
            $key = defined('ECOMMERCE_CRM_KEY') ? (string) ECOMMERCE_CRM_KEY : (string) getenv('ECOMMERCE_CRM_KEY');

            if ($key === '') {
                $lines = @file(ABSPATH.'.env', FILE_IGNORE_NEW_LINES) ?: [];
                foreach ($lines as $line) {
                    if (preg_match('/^\s*ECOMMERCE_CRM_KEY\s*=\s*["\']?([\x21-\x7E]+?)["\']?\s*$/', $line, $matches)) {
                        $key = $matches[1];
                    }
                }
            }

            $key = strlen($key) >= self::MIN_KEY_LENGTH ? $key : '';
        }

        return $key;
    }
}

Ecommerce_CRM_Bridge::register();
