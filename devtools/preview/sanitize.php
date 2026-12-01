<?php
/**
 * Sanitizes the CLIENT PREVIEW database. Run only through devtools/preview/build.ps1
 * (wp eval-file with GRIFES_PREVIEW=1). Refuses to run against any other database.
 *
 * Keeps: published catalog (products, variations, categories, brands, attributes, prices, stock, photos),
 * pages, menus, theme settings, shipping/tax configuration (no credentials).
 * Removes: orders and everything derived from them, customers/users, sessions, carts, API keys, webhooks,
 * payment tokens, payment/shipping/hosting/mail credentials, logs, notes, revisions, transients.
 */

defined( 'ABSPATH' ) || exit( 1 );
global $wpdb;

if ( 'grifes_preview' !== DB_NAME || ! defined( 'GRIFES_PREVIEW' ) ) {
	WP_CLI::error( 'Refusing to sanitize: not the grifes_preview database.' );
}
$p   = $wpdb->prefix;
$log = static function ( string $m ) { WP_CLI::log( '  - ' . $m ); };

/* 1. Orders, customers, carts, logs, scheduled jobs: emptied */
$tables = array(
	'wc_orders', 'wc_orders_meta', 'wc_order_addresses', 'wc_order_operational_data', 'wc_order_product_lookup',
	'wc_order_stats', 'wc_order_coupon_lookup', 'wc_order_tax_lookup', 'wc_customer_lookup', 'wc_download_log',
	'woocommerce_order_items', 'woocommerce_order_itemmeta', 'woocommerce_sessions', 'woocommerce_api_keys',
	'woocommerce_payment_tokens', 'woocommerce_payment_tokenmeta', 'woocommerce_downloadable_product_permissions',
	'woocommerce_log', 'wc_webhooks', 'wc_rate_limits', 'wc_reserved_stock', 'wc_stock_notifications',
	'wc_stock_notificationmeta', 'wc_admin_notes', 'wc_admin_note_actions', 'actionscheduler_actions',
	'actionscheduler_logs', 'actionscheduler_claims', 'hostinger_reach_carts', 'hostinger_reach_contact_lists',
	'hostinger_reach_forms',
);
foreach ( $tables as $t ) {
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) ) {
		$wpdb->query( "TRUNCATE TABLE `{$p}{$t}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
$log( 'emptied ' . count( $tables ) . ' order/customer/session/log tables' );

/* 2. Posts that are not public catalog/content: orders (legacy/placeholder), revisions, drafts, changesets, trash */
$ids = $wpdb->get_col(
	"SELECT ID FROM {$p}posts WHERE post_type IN ('shop_order','shop_order_refund','shop_order_placehold','shop_subscription','customize_changeset','revision','oembed_cache','user_request','wp_template_part_revision')
	 OR post_status IN ('auto-draft','trash')"
);
if ( $ids ) {
	$in = implode( ',', array_map( 'intval', $ids ) );
	$wpdb->query( "DELETE FROM {$p}postmeta WHERE post_id IN ($in)" );
	$wpdb->query( "DELETE FROM {$p}term_relationships WHERE object_id IN ($in)" );
	$wpdb->query( "DELETE FROM {$p}posts WHERE ID IN ($in)" );
}
// Variations of removed (trashed) products.
$wpdb->query( "DELETE v FROM {$p}posts v LEFT JOIN {$p}posts par ON par.ID = v.post_parent WHERE v.post_type = 'product_variation' AND par.ID IS NULL" );
$wpdb->query( "DELETE pm FROM {$p}postmeta pm LEFT JOIN {$p}posts po ON po.ID = pm.post_id WHERE po.ID IS NULL" );
$log( 'removed ' . count( $ids ) . ' non-public posts (orders, revisions, drafts, trash)' );

/* 3. Comments: order notes etc. removed; remaining public comments anonymised */
$wpdb->query( "DELETE FROM {$p}comments WHERE comment_type NOT IN ('comment','review') OR comment_approved <> '1'" );
$wpdb->query( "DELETE cm FROM {$p}commentmeta cm LEFT JOIN {$p}comments c ON c.comment_ID = cm.comment_id WHERE c.comment_ID IS NULL" );
$wpdb->query( "UPDATE {$p}comments SET comment_author_email = '', comment_author_IP = '', comment_agent = '', comment_author_url = '', user_id = 0" );
$log( 'comments: order notes removed, public comments anonymised' );

/* 4. Users: all real accounts removed; one locked placeholder owns the content */
$wpdb->query( "TRUNCATE TABLE {$p}users" );
$wpdb->query( "TRUNCATE TABLE {$p}usermeta" );
$wpdb->insert(
	"{$p}users",
	array(
		'ID'                  => 1,
		'user_login'          => 'preview-' . wp_generate_password( 8, false ),
		'user_pass'           => '*', // not a valid hash: nobody can log in
		'user_nicename'       => 'grifes-de-luxo',
		'user_email'          => 'preview@example.invalid',
		'user_registered'     => current_time( 'mysql', true ),
		'user_status'         => 0,
		'display_name'        => 'Grifes de Luxo',
	)
);
$wpdb->query( "UPDATE {$p}posts SET post_author = 1" );
$log( 'users: all accounts removed (1 locked placeholder, no login possible)' );

/* 5. Credentials and identifiers */
$delete = $wpdb->get_col(
	"SELECT option_name FROM {$p}options WHERE
		option_name LIKE '\_mp\_%' OR option_name LIKE 'mp\_%' OR option_name LIKE 'mercadopago%'
		OR option_name LIKE 'woocommerce\_woo-mercado-pago%' OR option_name LIKE 'woocommerce\_rede%'
		OR option_name LIKE 'woocommerce\_integration\_rede%' OR option_name LIKE 'woocommerce\_paypal%'
		OR option_name LIKE 'woocommerce\_ppcp%' OR option_name LIKE 'woocommerce\_stripe%'
		OR option_name = 'woocommerce_maxmind_geolocation_settings' OR option_name = 'woocommerce_share_key'
		OR option_name LIKE 'envioecom\_api%' OR option_name LIKE 'envioecom\_token%' OR option_name LIKE 'envioecom\_secret%'
		OR option_name LIKE 'hostinger%' OR option_name LIKE 'external\_updates-hostinger%' OR option_name LIKE 'puc\_external\_updates%'
		OR option_name LIKE 'amplitude%' OR option_name LIKE 'mailserver\_%' OR option_name = 'recovery_keys'
		OR option_name LIKE 'jetpack%' OR option_name LIKE 'wpcom%' OR option_name LIKE 'woocommerce\_helper%'
		OR option_name LIKE '%\_transient\_%' OR option_name LIKE '%license\_key%' OR option_name LIKE '%api\_key%'
		OR option_name LIKE '%access\_token%' OR option_name LIKE '%secret%'"
);
foreach ( $delete as $o ) {
	$wpdb->delete( "{$p}options", array( 'option_name' => $o ) );
}
$log( 'deleted ' . count( $delete ) . ' credential/identifier/transient options' );

// EnvioEcom: keep the (non-secret) shipping rules, switch off its webhooks.
foreach ( array( 'envioecom_webhook_order_created', 'envioecom_webhook_order_updated', 'envioecom_auto_complete', 'envioecom_auto_update' ) as $o ) {
	if ( false !== get_option( $o ) ) {
		update_option( $o, '0' );
	}
}

/* 6. Contact addresses → non-deliverable placeholder; indexing off; store open to the protected preview */
foreach ( array( 'admin_email', 'new_admin_email', 'woocommerce_email_from_address', 'woocommerce_stock_email_recipient', 'woocommerce_pos_store_email', 'woocommerce_email_reply_to_address' ) as $o ) {
	if ( false !== get_option( $o ) && '' !== get_option( $o ) ) {
		update_option( $o, 'preview@example.invalid' );
	}
}
foreach ( $wpdb->get_col( "SELECT option_name FROM {$p}options WHERE option_name LIKE 'woocommerce\_%\_settings' AND option_value LIKE '%recipient%'" ) as $o ) {
	$v = get_option( $o );
	if ( is_array( $v ) && isset( $v['recipient'] ) ) {
		$v['recipient'] = 'preview@example.invalid';
		update_option( $o, $v );
	}
}
update_option( 'blog_public', '0' );            // search engines: "discourage"
update_option( 'woocommerce_coming_soon', 'no' ); // the preview itself is protected by Cloudflare Access
update_option( 'users_can_register', '0' );
update_option( 'woocommerce_enable_myaccount_registration', 'no' );
update_option( 'woocommerce_enable_signup_and_login_from_checkout', 'no' );
update_option( 'woocommerce_enable_guest_checkout', 'yes' );
$log( 'contact e-mails replaced with preview@example.invalid; indexing off; registration off' );

wp_cache_flush();
WP_CLI::success( 'Preview database sanitized.' );
