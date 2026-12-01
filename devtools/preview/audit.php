<?php
/**
 * Audits the sanitized CLIENT PREVIEW database (run by devtools/preview/build.ps1). Exits non-zero on any finding.
 * Prints locations (table.column + count) only – never the matched values.
 */

defined( 'ABSPATH' ) || exit( 1 );
global $wpdb;
if ( 'grifes_preview' !== DB_NAME ) {
	WP_CLI::error( 'Not the preview database.' );
}
$p        = $wpdb->prefix;
$problems = 0;
$fail     = static function ( string $m ) use ( &$problems ) { $problems++; WP_CLI::warning( $m ); };

// 1. Tables that must be empty.
// (actionscheduler_actions is refilled by plugins with their own maintenance jobs on every load – checked by hook below.)
$jobs = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}actionscheduler_actions WHERE hook REGEXP 'webhook|mail|envio|mercado|payment|order'" );
if ( $jobs ) {
	$fail( "$jobs scheduled webhook/mail/payment/order job(s)" );
}
foreach ( array( 'wc_orders', 'wc_order_addresses', 'wc_orders_meta', 'woocommerce_order_items', 'wc_customer_lookup', 'woocommerce_sessions', 'woocommerce_api_keys', 'wc_webhooks', 'woocommerce_payment_tokens' ) as $t ) {
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $p . $t ) ) && (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$p}{$t}`" ) ) { // phpcs:ignore
		$fail( "$t is not empty" );
	}
}
if ( (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}posts WHERE post_type IN ('shop_order','shop_order_refund','shop_order_placehold')" ) ) {
	$fail( 'order posts remain' );
}
if ( 1 !== (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}users" ) || '*' !== $wpdb->get_var( "SELECT user_pass FROM {$p}users LIMIT 1" ) ) {
	$fail( 'users table is not the single locked placeholder' );
}

// 2. Pattern scan over every text column of every table.
$patterns = array(
	'e-mail address'       => "[A-Za-z0-9._%+-]+@[A-Za-z0-9-]+\\.[A-Za-z.]{2,}",
	'CPF'                  => '[0-9]{3}\\.[0-9]{3}\\.[0-9]{3}-[0-9]{2}',
	'Mercado Pago token'   => '(APP_USR|TEST)-[0-9]{6,}',
	'JWT / bearer token'   => 'eyJ[A-Za-z0-9_-]{20,}\\.',
	'private key'          => 'BEGIN [A-Z ]*PRIVATE KEY',
	'phone (BR mobile)'    => '\\(?[1-9]{2}\\)?[ ]?9[0-9]{4}-?[0-9]{4}',
);
// Public content where a business address/phone may legitimately appear (pages, product text) – reported, not failed.
$public = array( "{$p}posts.post_content", "{$p}posts.post_excerpt", "{$p}posts.post_title" );
$allow  = 'preview@example.invalid';

$cols = $wpdb->get_results(
	$wpdb->prepare(
		"SELECT table_name AS t, column_name AS c FROM information_schema.columns
		 WHERE table_schema = %s AND data_type IN ('char','varchar','tinytext','text','mediumtext','longtext')",
		DB_NAME
	)
);
$public_hits = array();
foreach ( $cols as $col ) {
	foreach ( $patterns as $label => $re ) {
		$n = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM `{$col->t}` WHERE `{$col->c}` REGEXP %s AND `{$col->c}` NOT LIKE %s", $re, '%' . $allow . '%' ) // phpcs:ignore
		);
		if ( ! $n ) {
			continue;
		}
		$where = "{$col->t}.{$col->c}";
		if ( in_array( $where, $public, true ) ) {
			$public_hits[] = "$where: $n × $label";
		} else {
			$fail( "$where: $n row(s) match $label" );
		}
	}
}
foreach ( $public_hits as $h ) {
	WP_CLI::log( "  (public content) $h" );
}

if ( $problems ) {
	WP_CLI::error( "$problems finding(s) – the preview must NOT be exposed." );
}
WP_CLI::success( 'Audit clean: no orders, customers, accounts, credentials or personal-data patterns outside public page content.' );
