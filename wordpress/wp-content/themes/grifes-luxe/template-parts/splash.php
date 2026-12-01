<?php
/**
 * Cinematic intro ("Vitrine Dourada") shown over the home page once per browsing session.
 *
 * - Hidden unless the inline head script adds `gl-intro` to <html> (first visit of the session, landing on
 *   the home page, not coming from an internal page). No-JS visitors and crawlers never see it.
 * - The product is a real catalog item with its original Media Library photo (no generated imagery);
 *   name, brand and price are read live from WooCommerce.
 * - Typography and controls are HTML (responsive, accessible); motion is CSS (transform/opacity only)
 *   orchestrated by assets/js/splash.js.
 *
 * @var WC_Product $args['product']
 */

defined( 'ABSPATH' ) || exit;

$grifes_p = $args['product'] ?? null;
if ( ! $grifes_p instanceof WC_Product ) {
	return;
}
$grifes_img_id = (int) $grifes_p->get_image_id();
$grifes_brand  = function_exists( 'grifes_core_product_brand' ) ? grifes_core_product_brand( $grifes_p ) : '';
$grifes_logo   = get_stylesheet_directory_uri() . '/assets/img/';

/** Split a string into animated letter spans (keeps words together for line breaking). */
$grifes_letters = static function ( string $text, int $start = 0 ): string {
	$out = '';
	$i   = $start;
	foreach ( explode( ' ', $text ) as $w => $word ) {
		$out .= $w ? '<span class="sp-sp"> </span>' : '';
		$out .= '<span class="sp-word">';
		foreach ( mb_str_split( $word ) as $ch ) {
			$out .= sprintf( '<span class="sp-l" style="--i:%d">%s</span>', $i++, esc_html( $ch ) );
		}
		$out .= '</span>';
	}
	return $out;
};
/** Words that rise out of a mask. */
$grifes_words = static function ( string $text, int $start = 0, string $em = '' ): string {
	$out = '';
	foreach ( explode( ' ', $text ) as $k => $word ) {
		$cls  = ( $em && $word === $em ) ? ' sp-em' : '';
		$out .= sprintf( '<span class="sp-mask"><span class="sp-w%s" style="--i:%d">%s</span></span> ', $cls, $start + $k, esc_html( $word ) );
	}
	return trim( $out );
};
?>
<div class="sp" id="gl-splash" role="dialog" aria-modal="true" aria-labelledby="sp-title" aria-describedby="sp-desc" tabindex="-1">
	<div class="sp-scene" aria-hidden="true">
		<div class="sp-bg"></div>
		<div class="sp-spot"></div>
		<div class="sp-sweep"></div>
		<div class="sp-sweep sp-sweep--v"></div>
		<div class="sp-grain"></div>
	</div>

	<div class="sp-stage">
		<figure class="sp-vitrine" aria-hidden="true">
			<div class="sp-halo"><span></span><span></span></div>
			<div class="sp-floor"></div>
			<div class="sp-arch">
				<div class="sp-arch__photo">
					<?php
					echo wp_get_attachment_image(
						$grifes_img_id,
						'large',
						false,
						array(
							'class'         => 'sp-arch__img',
							'alt'           => '',
							'loading'       => 'eager',
							'fetchpriority' => 'high',
							'decoding'      => 'async',
							'sizes'         => '(max-width: 767px) 70vw, 40vw',
						)
					);
					?>
				</div>
				<span class="sp-arch__glass"></span>
				<span class="sp-arch__rim"></span>
			</div>
			<div class="sp-near"><span></span><span></span></div>
		</figure>

		<a class="sp-tag" href="<?php echo esc_url( $grifes_p->get_permalink() ); ?>" tabindex="-1">
			<span class="sp-tag__kicker"><?php esc_html_e( 'Na vitrine', 'grifes-luxe' ); ?><?php echo $grifes_brand ? ' · ' . esc_html( $grifes_brand ) : ''; ?></span>
			<span class="sp-tag__name"><?php echo esc_html( $grifes_p->get_name() ); ?></span>
			<span class="sp-tag__price"><?php echo wp_kses_post( $grifes_p->get_price_html() ); ?></span>
		</a>

		<div class="sp-copy">
			<div class="sp-brand">
				<span class="sp-crown">
					<img class="sp-crown__img" src="<?php echo esc_url( $grifes_logo . 'logo-crown.webp' ); ?>" width="520" height="358" alt="" decoding="async">
					<span class="sp-crown__shine" style="--mask:url('<?php echo esc_url( $grifes_logo . 'logo-crown.webp' ); ?>')"></span>
				</span>
				<h1 class="sp-name" id="sp-title">
					<span class="screen-reader-text"><?php esc_html_e( 'Grifes de Luxo', 'grifes-luxe' ); ?></span>
					<span class="sp-name__metal" aria-hidden="true"><?php echo $grifes_letters( __( 'Grifes de Luxo', 'grifes-luxe' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
										<span class="sp-name__trail" aria-hidden="true"></span>
				</h1>
				<p class="sp-motto"><span class="sp-motto__line"></span><span class="sp-motto__text"><?php esc_html_e( 'Moda & Sofisticação', 'grifes-luxe' ); ?></span><span class="sp-motto__line"></span></p>
			</div>

			<p class="sp-lede"><?php echo $grifes_words( __( 'Elegância em cada detalhe.', 'grifes-luxe' ), 0, __( 'detalhe.', 'grifes-luxe' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
			<p class="sp-desc" id="sp-desc"><?php esc_html_e( 'Descubra peças que traduzem o seu estilo.', 'grifes-luxe' ); ?></p>

			<button class="sp-enter" type="button" data-sp-enter>
				<span class="sp-enter__face"><?php esc_html_e( 'Entrar na loja', 'grifes-luxe' ); ?><svg class="sp-enter__arrow" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 12h15m-5-6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
			</button>
		</div>
	</div>

	<div class="sp-controls">
		<button class="sp-ctl" type="button" data-sp-replay><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.6-5.9M4 4v4h4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span><?php esc_html_e( 'Rever', 'grifes-luxe' ); ?></span></button>
		<button class="sp-ctl" type="button" data-sp-skip><span><?php esc_html_e( 'Pular introdução', 'grifes-luxe' ); ?></span><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="m6 6 6 6-6 6M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
	</div>
	<div class="sp-progress" aria-hidden="true"><span></span></div>
	<div class="sp-flash" aria-hidden="true"></div>
</div>
