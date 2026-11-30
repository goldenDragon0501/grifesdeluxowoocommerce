<?php
/**
 * Plugin Name:       Grifes Core
 * Description:       Commerce helpers for Grifes de Luxo: department/brand navigation built from the real catalog, brand label on product cards and catalog queries for the storefront. Read-only – never changes products, prices, payments or shipping.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Grifes de Luxo
 * Text Domain:       grifes-core
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'GRIFES_CORE_VERSION', '1.0.0' );
define( 'GRIFES_CORE_DIR', plugin_dir_path( __FILE__ ) );

require_once GRIFES_CORE_DIR . 'includes/catalog.php';
require_once GRIFES_CORE_DIR . 'includes/storefront.php';
