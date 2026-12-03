<?php
/**
 * CLIENT PREVIEW only (loaded when GRIFES_PREVIEW is defined): the preview is a DEMONSTRATION.
 *  - a fixed notice on every page says so (no prices, availability or authenticity are confirmed; no orders);
 *  - the store's authenticity statements (announcement bar, side menu card, home benefits, product assurances)
 *    are replaced by neutral wording, because authenticity is not independently confirmed for the preview items.
 * The theme and the production website are not changed.
 */
if ( ! defined( 'ABSPATH' ) || ! defined( 'GRIFES_PREVIEW' ) ) {
	return;
}

add_filter(
	'gettext_grifes-luxe',
	static function ( $translation, $text ) {
		static $map = array(
			'Produtos originais com tags e QR code'            => 'Prévia de demonstração — catálogo em preparação',
			'Produtos originais'                               => 'Prévia de demonstração',
			'Peças com tags, QR code interno e dust bag da marca.' => 'Preço, disponibilidade e condição de cada peça são confirmados no atendimento.',
			'Originais com tags e QR code'                     => 'Peças selecionadas, sob consulta',
			'Produtos originais, com tags e QR code interno'   => 'Detalhes de cada peça confirmados no atendimento',
		);
		return $map[ $text ] ?? $translation;
	},
	10,
	2
);

add_action(
	'wp_body_open',
	static function () {
		echo '<div class="gl-demo-note" role="note">Prévia de demonstração — não é a loja publicada. '
			. 'Preços, disponibilidade e autenticidade das peças ainda não foram confirmados; pedidos estão desativados.</div>';
	},
	1
);
add_action(
	'wp_head',
	static function () {
		echo '<style>.gl-demo-note{position:relative;z-index:1000;background:#C5A059;color:#062D24;font:600 12px/1.4 system-ui,sans-serif;'
			. 'text-align:center;padding:6px 12px;letter-spacing:.02em}</style>';
	}
);
