<?php

namespace _PhpScoper49b7fb145456;

/*
* Plugin Name: POK Payment Gateway
* Author: RPay - Flamur Shala
* Author URI: http://pokpay.io/
* Version: 1.2.0
* Description: POK Payment Gateway for WooCommerce
* WC requires at least: 6.8.0
* WC tested up to: 10.3.5
* Text Domain: pok-payment-gateway
*
* @package PokPay
*/
// Exit if accessed directly.
if (!\defined('ABSPATH')) {
    exit;
}
/**
 * WC Pok Payment gateway plugin class.
 *
 * @class WC_Pok_Payments
 */
class WC_Pok_Payments
{
    /**
     * Plugin bootstrapping.
     */
    public static function init()
    {
        add_action('plugins_loaded', array(__CLASS__, 'includes'), 0);
        add_filter('woocommerce_payment_gateways', array(__CLASS__, 'add_gateway'));
        add_action('woocommerce_blocks_loaded', array(__CLASS__, 'woocommerce_gateway_pok_woocommerce_block_support'));
        add_action('template_redirect', array(__CLASS__, 'kt_handle_pok_failed_return'));
        add_action('woocommerce_thankyou_pok', array(__CLASS__, 'kt_clear_cart_after_successful_pok_payment'));
        add_action('before_woocommerce_init', function () {
            if (\class_exists(\Automattic\WooCommerce\Utilities\FeaturesUtil::class)) {
                \Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility('custom_order_tables', __FILE__, \true);
            }
        });
    }
    /**
     * Add the Pok Payment gateway to the list of available gateways.
     *
     * @param array
     */
    public static function add_gateway($gateways)
    {
        $gateways[] = 'WC_Gateway_Pok';
        return $gateways;
    }
    /**
     * Plugin includes.
     */
    public static function includes()
    {
        // Make the WC_Gateway_Pok class available.
        if (\class_exists('\WC_Payment_Gateway')) {
            require_once 'includes/class-wc-gateway-pok.php';
        }
    }
    /**
     * Plugin url.
     *
     * @return string
     */
    public static function plugin_url()
    {
        return untrailingslashit(plugins_url('/', __FILE__));
    }
    /**
     * Plugin url.
     *
     * @return string
     */
    public static function plugin_abspath()
    {
        return trailingslashit(plugin_dir_path(__FILE__));
    }
    /**
     * Registers WooCommerce Blocks integration.
     *
     */
    public static function woocommerce_gateway_pok_woocommerce_block_support()
    {
        if (\class_exists('\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType')) {
            require_once 'includes/blocks/class-wc-pok-payments-blocks.php';
            add_action('woocommerce_blocks_payment_method_type_registration', function (\Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry) {
                $payment_method_registry->register(new WC_Gateway_Pok_Blocks_Support());
            });
        }
    }

    public static function kt_handle_pok_failed_return()
    {
        if (\is_admin() || (defined('DOING_AJAX') && DOING_AJAX)) {
            return;
        }

        if (!\function_exists('is_page') || !\is_page('checkout-kicktick')) {
            return;
        }

        $pokStatus = isset($_GET['pok_status']) ? wc_clean(wp_unslash($_GET['pok_status'])) : '';
        if ('failed' !== $pokStatus) {
            return;
        }

        wc_add_notice(
            __('Your payment was declined or failed. Please try again or choose another payment method.', 'woocommerce-gateway-pok'),
            'error'
        );

        wp_safe_redirect(home_url('/checkout-kicktick/'));
        exit;
    }

    public static function kt_clear_cart_after_successful_pok_payment()
    {
        if (function_exists('WC') && WC()->cart) {
            WC()->cart->empty_cart();
        }
    }
}
/**
 * WC Pok Payment gateway plugin class.
 *
 * @class WC_Pok_Payments
 */
\class_alias('_PhpScoper49b7fb145456\WC_Pok_Payments', 'WC_Pok_Payments', \false);
WC_Pok_Payments::init();
