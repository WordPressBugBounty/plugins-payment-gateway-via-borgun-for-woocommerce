<?php
/*
  Plugin Name: Payment gateway via Teya SecurePay for WooCommerce
  Plugin URI: https://profiles.wordpress.org/tacticais/
  Description: Extends WooCommerce with a <a href="https://docs.borgun.is/hostedpayments/securepay/" target="_blank">Teya SecurePay</a> gateway.
  Version: 1.3.44
  Author: Tactica
  Author URI: http://tactica.is
  Text Domain: payment-gateway-via-borgun-for-woocommerce
  Domain Path: /languages
  Requires at least: 5.0
  Requires PHP: 7.0
  WC requires at least: 3.2.3
  License: GNU General Public License v3.0
  License URI: https://www.gnu.org/licenses/gpl-3.0.html
 */

// Stop if this file is opened directly instead of loaded by WordPress.
defined( 'ABSPATH' ) || exit;

define( 'BORGUN_VERSION', '1.3.44' );
define( 'BORGUN_DIR', plugin_dir_path( __FILE__ ) );
define( 'BORGUN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare plugin compatibility with WooCommerce HPOS.
 *
 */
add_action(
	'before_woocommerce_init',
	function() {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

add_action( 'plugins_loaded', 'borgun_woocommerce_init', 0 );
function borgun_woocommerce_init() {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	//Add the gateway to woocommerce
	require_once BORGUN_DIR . '/includes/class-wc-gateway-borgun.php';
	add_filter( 'woocommerce_payment_gateways', 'borgun_woocommerce_gateway' );
	function borgun_woocommerce_gateway( $methods ) {
		$methods[] = 'Borgun_Woocommerce_Gateway';

		return $methods;
	}

	add_action( 'woocommerce_cancelled_order', 'borgun_cancel_order' );
	function borgun_cancel_order( $order_id ){
		if ( function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
		} else {
			$order = new WC_Order( $order_id );
		}
		if( !empty($order) && $order->get_payment_method() == 'borgun' ) {
			$borgun_settings = get_option('woocommerce_borgun_settings');
			if( !empty($borgun_settings) && !empty( $borgun_settings['cancelurl'] ) ){
					wp_safe_redirect( $borgun_settings['cancelurl'] );
					exit;
			}
		}
	}
}

add_action( 'plugins_loaded', 'borgun_woocommerce_textdomain' );
/**
 * Load the plugin's translations.
 *
 * The text domain is the wordpress.org slug, payment-gateway-via-borgun-for-woocommerce, so
 * translations from translate.wordpress.org load on their own. Before 1.3.44 it was
 * borgun_woocommerce; a .mo file a store made under that name is still loaded, after any
 * file under the new name, so those stores keep their wording.
 *
 * With WPML, the gateway's strings follow WPML's current language instead of the user locale.
 */
function borgun_woocommerce_textdomain(){
	$domain = 'payment-gateway-via-borgun-for-woocommerce';

	// The plugin's own languages/ folder; the filter lets a site point it elsewhere.
	$lang_dir = apply_filters( 'borgun_languages_directory', BORGUN_DIR . 'languages/' );

	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	$current_lang = apply_filters( 'wpml_current_language', NULL );
	if($current_lang){
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$languages = apply_filters( 'wpml_active_languages', NULL );
		$locale = ( isset($languages[$current_lang]) && isset($languages[$current_lang]['default_locale']) ) ? $languages[$current_lang]['default_locale'] : '' ;
	}else{
		$locale = get_user_locale();
	}

	// First match wins: wp-content/languages/plugins/ before the plugin's folder, the new
	// name before the old one.
	foreach ( array( $domain, 'borgun_woocommerce' ) as $file_prefix ) {
		$mofile = sprintf( '%1$s-%2$s.mo', $file_prefix, $locale );
		foreach ( array( WP_LANG_DIR . '/plugins/' . $mofile, $lang_dir . $mofile ) as $path ) {
			if ( file_exists( $path ) ) {
				load_textdomain( $domain, $path );
				return;
			}
		}
	}

	// Nothing found here: WordPress loads the language pack from translate.wordpress.org
	// itself, the first time a string is translated (load_plugin_textdomain() is no longer
	// needed for a plugin whose text domain is its wordpress.org slug).
}

add_action( 'woocommerce_blocks_loaded', 'borgun_woocommerce_blocks_support' );
function borgun_woocommerce_blocks_support() {
  if ( class_exists( 'Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {

	require_once BORGUN_DIR . 'includes/class-payment-method-borgun-registration.php';
	add_action(
		'woocommerce_blocks_payment_method_type_registration',
		function( Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry ) {
			$payment_method_registry->register( new Borgun_Woocommerce_Blocks_Registration );
		}
	);
  }
}

add_action( 'wp_enqueue_scripts', 'borgun_woocommerce_borgun_assets' );
function borgun_woocommerce_borgun_assets() {
  if (function_exists('is_woocommerce')){
    if( is_checkout() || is_checkout_pay_page() ){
      wp_register_style( 'teya-styles', BORGUN_URL . 'assets/css/styles.css', [], BORGUN_VERSION);
      wp_enqueue_style( 'teya-styles' );
    }
  }
}

/**
 * Check API response on order-received wc_endpoint
 *
 */
add_action( 'wp', 'borgun_woocommerce_check_borgun_response', 10);
function borgun_woocommerce_check_borgun_response() {
	if (!is_checkout() || !is_wc_endpoint_url( 'order-received' ) ) return;

	global $wp;
	$order_id = absint( $wp->query_vars['order-received'] ?? 0 );
	if(!$order_id) return;

	$order = wc_get_order( $order_id );
	if ( !$order || is_wp_error( $order ) ) return;

	if( $order->is_paid() ) return;

	if( $order->get_payment_method() != 'borgun' ) return;

	$payment_gateways = WC()->payment_gateways()->payment_gateways();
	if ( !isset( $payment_gateways['borgun'] ) ) return;

	$gateway = $payment_gateways['borgun'];
	if( method_exists($gateway, 'check_confirmation_borgun_response') )
		$gateway->check_confirmation_borgun_response($order);
}