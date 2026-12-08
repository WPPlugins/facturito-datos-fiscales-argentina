<?php
/**
 * Plugin Name:       Facturito Datos Fiscales Argentina for WooCommerce
 * Description:       Pide condición frente al IVA, CUIT/DNI y razón social en el checkout, los valida (dígito verificador del CUIT, tope de ARCA para consumidor final) e indica qué factura corresponde (A, B o C). Exporta un CSV para facturar.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            cliftonrmaize
 * Author URI:        https://profiles.wordpress.org/cliftonrmaize/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       facturito-datos-fiscales-argentina
 * WC requires at least: 9.0
 * WC tested up to:   11.3
 *
 * @package DatosFiscalesARCA
 */

defined( 'ABSPATH' ) || exit;

define( 'DFARCA_VERSION', '0.1.0' );
define( 'DFARCA_DIR', plugin_dir_path( __FILE__ ) );
define( 'DFARCA_DONAR_URL', 'https://ko-fi.com/leonicapps' ); // Enlace de donación. Vacío = no se muestra.

require_once DFARCA_DIR . 'includes/class-validador.php';
require_once DFARCA_DIR . 'includes/class-comprobante.php';
require_once DFARCA_DIR . 'includes/class-datos.php';
require_once DFARCA_DIR . 'includes/class-checkout.php';
require_once DFARCA_DIR . 'includes/class-admin.php';

// Compatible con HPOS y con el checkout de bloques.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);

add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		DFARCA_Checkout::init();
		DFARCA_Admin::init();
	}
);

// Enlace "Donar" en la lista de plugins.
add_filter(
	'plugin_row_meta',
	function ( $links, $file ) {
		if ( DFARCA_DONAR_URL && plugin_basename( __FILE__ ) === $file ) {
			$links[] = '<a href="' . esc_url( DFARCA_DONAR_URL ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Donar', 'facturito-datos-fiscales-argentina' ) . '</a>';
		}
		return $links;
	},
	10,
	2
);
