<?php
/**
 * Cinematic home intro, shown over the home page once per browsing session.
 *
 * Concepts (grifes_luxe_splash_concept): vitrine | editorial | galeria – they share the brand formation,
 * copy, controls and 5-second timeline; only the scene differs.
 *
 * - Hidden unless the inline head script adds `gl-intro` to <html> (first visit of the session, landing on
 *   the home page, not coming from an internal page). No-JS visitors and crawlers never see it.
 * - Only real catalog products with their original Media Library photos (no generated imagery);
 *   names, brands and prices are read live from WooCommerce.
 * - Typography and controls are HTML (responsive, accessible); motion is CSS (transform/opacity),
 *   orchestrated by assets/js/splash.js.
 *
 * @var array $args { concept, product, images, products } from grifes_luxe_splash_data().
 */

defined( 'ABSPATH' ) || exit;

$grifes_concept = $args['concept'] ?? 'vitrine';
$grifes_p       = $args['product'] ?? null;
if ( ! $grifes_p instanceof WC_Product ) {
	return;
}
$grifes_brand = static fn( WC_Product $p ): string => function_exists( 'grifes_core_product_brand' ) ? grifes_core_product_brand( $p ) : '';
$grifes_logo  = get_stylesheet_directory_uri() . '/assets/img/';

/** Split a string into animated letter spans (keeps words together for line breaking). */
$grifes_letters = static function ( string $text ): string {
	$out = '';
	$i   = 0;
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
$grifes_words = static function ( string $text, string $em = '' ): string {
	$out = '';
	foreach ( explode( ' ', $text ) as $k => $word ) {
		$cls  = ( $em && $word === $em ) ? ' sp-em' : '';
		$out .= sprintf( '<span class="sp-mask"><span class="sp-w%s" style="--i:%d">%s</span></span> ', $cls, $k, esc_html( $word ) );
	}
	return trim( $out );
};
/** Live product label. */
$grifes_tag = static function ( WC_Product $p, string $kicker, string $extra = '' ) use ( $grifes_brand ): void {
	$b = $grifes_brand( $p );
	printf(
		'<a class="sp-tag" href="%s" tabindex="-1"><span class="sp-tag__kicker">%s%s</span><span class="sp-tag__name">%s</span><span class="sp-tag__price">%s</span>%s</a>',
		esc_url( $p->get_permalink() ),
		esc_html( $kicker ),
		$b ? ' · ' . esc_html( $b ) : '',
		esc_html( $p->get_name() ),
		wp_kses_post( $p->get_price_html() ),
		$extra // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built below from integers only.
	);
};
?>
<div class="sp sp--<?php echo esc_attr( $grifes_concept ); ?>" id="gl-splash" role="dialog" aria-modal="true" aria-labelledby="sp-title" aria-describedby="sp-desc" tabindex="-1">
	<div class="sp-scene" aria-hidden="true">
		<div class="sp-bg"></div>
		<div class="sp-spot"></div>
		<div class="sp-sweep"></div>
		<div class="sp-sweep sp-sweep--v"></div>
		<div class="sp-grain"></div>
	</div>

	<div class="sp-stage">
		<?php if ( 'vitrine' === $grifes_concept ) : ?>
			<figure class="sp-vitrine" aria-hidden="true">
				<div class="sp-halo"><span></span><span></span></div>
				<div class="sp-floor"></div>
				<div class="sp-arch">
					<div class="sp-arch__photo">
						<?php echo wp_get_attachment_image( (int) $grifes_p->get_image_id(), 'large', false, array( 'class' => 'sp-arch__img', 'alt' => '', 'loading' => 'eager', 'fetchpriority' => 'high', 'decoding' => 'async', 'sizes' => '(max-width: 767px) 70vw, 40vw' ) ); ?>
					</div>
					<span class="sp-arch__glass"></span>
					<span class="sp-arch__rim"></span>
				</div>
				<div class="sp-near"><span></span><span></span></div>
			</figure>
			<?php $grifes_tag( $grifes_p, __( 'Na vitrine', 'grifes-luxe' ) ); ?>

		<?php elseif ( 'editorial' === $grifes_concept ) : ?>
			<?php $grifes_imgs = $args['images'] ?? array(); ?>
			<div class="sp-reel" aria-hidden="true" style="--n:<?php echo (int) count( $grifes_imgs ); ?>">
				<div class="sp-reel__frames">
					<?php foreach ( $grifes_imgs as $k => $grifes_img ) : ?>
						<div class="sp-reel__frame" style="--k:<?php echo (int) $k; ?>">
							<?php echo wp_get_attachment_image( (int) $grifes_img, 'large', false, array( 'class' => 'sp-reel__img', 'alt' => '', 'loading' => 'eager', 'fetchpriority' => $k ? 'auto' : 'high', 'decoding' => 'async', 'sizes' => '(max-width: 767px) 100vw, 56vw' ) ); ?>
						</div>
					<?php endforeach; ?>
					<span class="sp-reel__leak"></span>
					<span class="sp-reel__shade"></span>
				</div>
				<span class="sp-reel__edge"></span>
			</div>
			<div class="sp-bars" aria-hidden="true"><span></span><span></span></div>
			<?php
			$grifes_count = sprintf( '<span class="sp-tag__count" aria-hidden="true" style="--n:%d">', (int) count( $grifes_imgs ) );
			foreach ( $grifes_imgs as $k => $unused ) {
				$grifes_count .= sprintf( '<i style="--k:%d"></i>', (int) $k );
			}
			$grifes_count .= '</span>';
			$grifes_tag( $grifes_p, __( 'Em cena', 'grifes-luxe' ), $grifes_count );
			?>

		<?php else : ?>
			<?php $grifes_ps = $args['products'] ?? array(); ?>
			<div class="sp-ring" aria-hidden="true" style="--n:<?php echo (int) count( $grifes_ps ); ?>">
				<div class="sp-ring__floor"></div>
				<div class="sp-ring__track">
					<div class="sp-ring__spin">
						<?php foreach ( $grifes_ps as $k => $grifes_rp ) : ?>
							<figure class="sp-card" style="--i:<?php echo (int) $k; ?>">
								<span class="sp-card__photo"><?php echo wp_get_attachment_image( (int) $grifes_rp->get_image_id(), 'medium_large', false, array( 'class' => 'sp-card__img', 'alt' => '', 'loading' => 'eager', 'decoding' => 'async', 'sizes' => '(max-width: 767px) 30vw, 14vw' ) ); ?></span>
								<?php $grifes_b = $grifes_brand( $grifes_rp ); ?>
								<?php if ( $grifes_b ) : ?>
									<figcaption class="sp-card__cap"><?php echo esc_html( $grifes_b ); ?></figcaption>
								<?php endif; ?>
							</figure>
						<?php endforeach; ?>
					</div>
				</div>
			</div>
		<?php endif; ?>

		<div class="sp-copy">
			<div class="sp-brand">
				<span class="sp-crown">
					<img class="sp-crown__img" src="<?php echo esc_url( $grifes_logo . 'logo-crown.webp' ); ?>" width="520" height="358" alt="" decoding="async">
					<span class="sp-crown__shine" style="--mask:url('<?php echo esc_url( $grifes_logo . 'logo-crown.webp' ); ?>')"></span>
				</span>
				<div class="sp-brand__text">
					<h1 class="sp-name" id="sp-title">
						<span class="screen-reader-text"><?php esc_html_e( 'Grifes de Luxo', 'grifes-luxe' ); ?></span>
						<span class="sp-name__metal" aria-hidden="true"><?php echo $grifes_letters( __( 'Grifes de Luxo', 'grifes-luxe' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="sp-name__trail" aria-hidden="true"></span>
					</h1>
					<p class="sp-motto"><span class="sp-motto__line"></span><span class="sp-motto__text"><?php esc_html_e( 'Moda & Sofisticação', 'grifes-luxe' ); ?></span><span class="sp-motto__line"></span></p>
				</div>
			</div>

			<div class="sp-invite">
				<p class="sp-lede"><?php echo $grifes_words( __( 'Elegância em cada detalhe.', 'grifes-luxe' ), __( 'detalhe.', 'grifes-luxe' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
				<p class="sp-desc" id="sp-desc"><?php esc_html_e( 'Descubra peças que traduzem o seu estilo.', 'grifes-luxe' ); ?></p>
				<button class="sp-enter" type="button" data-sp-enter>
					<span class="sp-enter__face"><?php esc_html_e( 'Entrar na loja', 'grifes-luxe' ); ?><svg class="sp-enter__arrow" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true"><path d="M4 12h15m-5-6 6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
				</button>
			</div>
		</div>
	</div>

	<div class="sp-controls">
		<button class="sp-ctl" type="button" data-sp-replay><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.6-5.9M4 4v4h4" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg><span><?php esc_html_e( 'Rever', 'grifes-luxe' ); ?></span></button>
		<button class="sp-ctl" type="button" data-sp-skip><span><?php esc_html_e( 'Pular introdução', 'grifes-luxe' ); ?></span><svg viewBox="0 0 24 24" width="15" height="15" aria-hidden="true"><path d="m6 6 6 6-6 6M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
	</div>
	<div class="sp-progress" aria-hidden="true"><span></span></div>
	<div class="sp-flash" aria-hidden="true"></div>
</div>
