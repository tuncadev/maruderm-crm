<?php
/**
 * Plugin Name: Ecommerce CRM Branding
 * Description: Public, read-only site name and logo for the independent CRM.
 */

defined('ABSPATH') || exit;

final class Ecommerce_CRM_Branding
{
    public static function register(): void
    {
        register_rest_route('ecommerce-crm/v1', '/branding', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => [self::class, 'read'],
        ]);
    }

    public static function read(): WP_REST_Response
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
            'logoUrl' => $logo ? esc_url_raw($logo, ['https']) : null,
        ]);
    }
}

add_action('rest_api_init', [Ecommerce_CRM_Branding::class, 'register']);
