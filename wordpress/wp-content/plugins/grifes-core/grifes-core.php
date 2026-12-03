<?php
/**
 * Plugin Name:       Grifes Core
 * Description:       Commerce helpers for Grifes de Luxo: department/group/brand navigation built from the real catalog, brand labels, Brazilian price display (R$ 2.590,00), CEP address autofill and validation at checkout (ViaCEP with BrasilAPI fallback) and catalog queries for the storefront, and "sob consulta" products (shown, not purchasable until released in the product editor). Read-only – never changes products, prices, payments or shipping.
 * Version:           1.4.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Requires Plugins:  woocommerce
 * Author:            Grifes de Luxo
 * Text Domain:       grifes-core
 * License:           GPL-2.0-or-later
 */

defined( 'ABSPATH' ) || exit;

define( 'GRIFES_CORE_VERSION', '1.4.0' );
define( 'GRIFES_CORE_DIR', plugin_dir_path( __FILE__ ) );

require_once GRIFES_CORE_DIR . 'includes/catalog.php';
require_once GRIFES_CORE_DIR . 'includes/storefront.php';
require_once GRIFES_CORE_DIR . 'includes/locale.php';
require_once GRIFES_CORE_DIR . 'includes/cep.php';
require_once GRIFES_CORE_DIR . 'includes/cart-flow.php';
require_once GRIFES_CORE_DIR . 'includes/consult.php';
