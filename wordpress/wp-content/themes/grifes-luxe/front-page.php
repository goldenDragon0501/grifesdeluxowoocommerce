<?php
/**
 * Home – compact shopping-dashboard layout:
 * panoramic hero carousel → benefits bar → 3 horizontal category banners → featured carousel + "Complete o look".
 * Products, photos, prices, counts and brands are read live from WooCommerce. Headline copy supplied by the
 * owner; benefit wording verified against the store's payment settings and policy pages.
 */

defined( 'ABSPATH' ) || exit;

get_header();

$grifes_depts    = grifes_luxe_departments();
$grifes_newest   = function_exists( 'grifes_core_showcase_products' ) ? grifes_core_showcase_products( 12 ) : array();
$grifes_featured = function_exists( 'grifes_core_hero_products' ) ? grifes_core_hero_products( 12 ) : $grifes_newest;
$grifes_jackets  = null;
foreach ( $grifes_depts as $d ) {
	if ( 'jaquetas' === $d['key'] ) {
		$grifes_jackets = $d;
	}
}
$grifes_img = static fn( $p ) => $p ? (int) $p->get_image_id() : 0;

/* ---------- Hero slides ---------- */
$grifes_slides   = array();
$grifes_slides[] = array(
	'eyebrow' => __( 'Nova coleção', 'grifes-luxe' ),
	'title'   => __( 'Elegância em cada detalhe.', 'grifes-luxe' ),
	'text'    => __( 'Descubra peças que traduzem o seu estilo.', 'grifes-luxe' ),
	'cta1'    => array( __( 'Explorar Coleção', 'grifes-luxe' ), grifes_luxe_shop_url() ),
	'cta2'    => array( __( 'Ver Novidades', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'orderby' => 'date' ) ) ),
	'images'  => array_slice( array_map( $grifes_img, $grifes_newest ), 0, 4 ),
	'feature' => $grifes_newest[0] ?? null,
);
if ( $grifes_jackets ) {
	foreach ( $grifes_jackets['groups'] as $g ) {
		$map  = grifes_core_department_map();
		$ids  = grifes_core_product_ids_in( $map['jaquetas']['groups'][ $g['key'] ]['slugs'] );
		$prods = $ids ? wc_get_products( array( 'include' => $ids, 'limit' => 4, 'orderby' => 'date', 'order' => 'DESC', 'status' => 'publish' ) ) : array();
		$grifes_slides[] = array(
			'eyebrow' => __( 'Coleção', 'grifes-luxe' ),
			'title'   => $g['label'],
			/* translators: %d: number of products */
			'text'    => sprintf( _n( '%d peça selecionada para você.', '%d peças selecionadas para você.', $g['count'], 'grifes-luxe' ), $g['count'] ),
			'cta1'    => array( __( 'Explorar Coleção', 'grifes-luxe' ), $g['url'] ),
			'cta2'    => array( __( 'Ver Novidades', 'grifes-luxe' ), grifes_luxe_shop_url( array( 'orderby' => 'date' ) ) ),
			'images'  => array_map( $grifes_img, $prods ),
			'feature' => $prods[0] ?? null,
		);
	}
}

/* ---------- Category banners: Jaquetas, Bolsas, Óculos (or the jacket groups when the others are hidden) ---------- */
$grifes_banners = array();
foreach ( $grifes_depts as $d ) {
	$grifes_banners[] = $d;
}
if ( count( $grifes_banners ) < 3 && $grifes_jackets ) {
	$grifes_banners = array();
	foreach ( $grifes_jackets['groups'] as $g ) {
		$grifes_banners[] = array( 'key' => $g['key'], 'label' => $g['label'], 'url' => $g['url'], 'count' => $g['count'], 'image' => $g['image'], 'groups' => array(), 'upcoming' => false );
	}
}
$grifes_banner_text = array(
	'jaquetas' => __( 'Femininas, masculinas e esqui das grandes maisons.', 'grifes-luxe' ),
	'bolsas'   => __( 'Nossa seleção de bolsas está sendo preparada.', 'grifes-luxe' ),
	'oculos'   => __( 'Nossa seleção de óculos está sendo preparada.', 'grifes-luxe' ),
);

/* ---------- Complete o look: real bags/sunglasses when they exist; local preview placeholder otherwise ---------- */
$grifes_accessories = array();
foreach ( $grifes_depts as $d ) {
	if ( in_array( $d['key'], array( 'bolsas', 'cintos', 'oculos' ), true ) && empty( $d['upcoming'] ) ) {
		$map = grifes_core_department_map();
		foreach ( grifes_core_product_ids_in( grifes_core_department_slugs( $map[ $d['key'] ] ) ) as $pid ) {
			$grifes_accessories[] = $pid;
		}
	}
}
$grifes_look_mode = $grifes_accessories ? 'live' : ( ( function_exists( 'grifes_core_show_upcoming' ) && grifes_core_show_upcoming() ) ? 'preview' : 'off' );

// Showcase tabs need each card's visual groups.
$grifes_groupof = array();
if ( $grifes_jackets ) {
	$map = grifes_core_department_map();
	foreach ( $grifes_jackets['groups'] as $g ) {
		foreach ( grifes_core_product_ids_in( $map['jaquetas']['groups'][ $g['key'] ]['slugs'] ) as $pid ) {
			$grifes_groupof[ $pid ][] = $g['key'];
		}
	}
}
$grifes_dept_icons = array( 'jaquetas' => 'hanger', 'bolsas' => 'handbag', 'calcados' => 'shoe', 'cintos' => 'belt', 'oculos' => 'glasses' );
?>

<section class="gl-hero" data-gl-carousel aria-roledescription="carousel" aria-label="<?php esc_attr_e( 'Destaques', 'grifes-luxe' ); ?>">
	<?php
	foreach ( $grifes_slides as $i => $s ) :
		$first = 0 === $i;
		$f     = $s['feature'];
		?>
		<article class="gl-hero__slide<?php echo $first ? ' is-active' : ''; ?>" aria-roledescription="slide" aria-label="<?php echo esc_attr( sprintf( '%d / %d', $i + 1, count( $grifes_slides ) ) ); ?>"<?php echo $first ? '' : ' aria-hidden="true"'; ?>>
			<div class="gl-hero__strip" aria-hidden="true">
				<?php foreach ( array_filter( $s['images'] ) as $n => $img ) : ?>
					<div class="gl-hero__tile"><?php echo wp_get_attachment_image( $img, 'medium_large', false, array( 'loading' => ( $first && $n < 4 ) ? 'eager' : 'lazy', 'sizes' => '25vw', 'alt' => '' ) ); ?></div>
				<?php endforeach; ?>
			</div>
			<div class="gl-hero__shade" aria-hidden="true"></div>
			<?php grifes_luxe_stage( 'hero', $s['title'] ); ?>
			<div class="gl-hero__content">
				<div class="gl-hero__copy">
					<p class="gl-hero__eyebrow"><span></span><?php echo esc_html( $s['eyebrow'] ); ?></p>
					<?php if ( $first ) : ?>
						<h1 class="gl-hero__title"><?php echo esc_html( $s['title'] ); ?></h1>
					<?php else : ?>
						<h2 class="gl-hero__title"><?php echo esc_html( $s['title'] ); ?></h2>
					<?php endif; ?>
					<p class="gl-hero__text"><?php echo esc_html( $s['text'] ); ?></p>
					<div class="gl-hero__ctas">
						<a class="gl-btn gl-btn--gold" href="<?php echo esc_url( $s['cta1'][1] ); ?>"<?php echo $first ? '' : ' tabindex="-1"'; ?>><?php echo esc_html( $s['cta1'][0] ); ?></a>
						<a class="gl-btn gl-btn--outline" href="<?php echo esc_url( $s['cta2'][1] ); ?>"<?php echo $first ? '' : ' tabindex="-1"'; ?>><?php echo esc_html( $s['cta2'][0] ); ?></a>
					</div>
				</div>
				<?php if ( $f ) : ?>
					<a class="gl-hero__feature" href="<?php echo esc_url( $f->get_permalink() ); ?>"<?php echo $first ? '' : ' tabindex="-1"'; ?>>
						<span class="gl-hero__feature-img"><?php echo wp_get_attachment_image( $f->get_image_id(), 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ); ?></span>
						<span class="gl-hero__feature-body">
							<small><?php esc_html_e( 'Em destaque', 'grifes-luxe' ); ?></small>
							<strong><?php echo esc_html( $f->get_name() ); ?></strong>
							<span class="price"><?php echo wp_kses_post( $f->get_price_html() ); ?></span>
						</span>
					</a>
				<?php endif; ?>
			</div>
		</article>
	<?php endforeach; ?>
	<?php if ( count( $grifes_slides ) > 1 ) : ?>
		<button type="button" class="gl-hero__arrow gl-hero__arrow--prev" data-gl-prev aria-label="<?php esc_attr_e( 'Anterior', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-l', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
		<button type="button" class="gl-hero__arrow gl-hero__arrow--next" data-gl-next aria-label="<?php esc_attr_e( 'Próximo', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-r', 18 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
		<div class="gl-hero__dots">
			<?php foreach ( $grifes_slides as $i => $s ) : ?>
				<button type="button" class="gl-hero__dot<?php echo 0 === $i ? ' is-active' : ''; ?>" data-gl-goto="<?php echo (int) $i; ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %d: slide number */ __( 'Ir para o slide %d', 'grifes-luxe' ), $i + 1 ) ); ?>"<?php echo 0 === $i ? ' aria-current="true"' : ''; ?>></button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</section>

<section class="gl-benefits" aria-label="<?php esc_attr_e( 'Vantagens', 'grifes-luxe' ); ?>">
	<ul class="gl-benefits__list">
		<li><?php echo grifes_luxe_icon( 'shield', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Compra segura', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Pagamento pelo Mercado Pago', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'card', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php echo esc_html( grifes_luxe_offers_boleto() ? __( 'Pix, cartão e boleto', 'grifes-luxe' ) : __( 'Pix e cartão', 'grifes-luxe' ) ); ?></strong><span><?php esc_html_e( 'Escolha como pagar', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'return', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Trocas em até 7 dias', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Após o recebimento', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'gem', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Qualidade e exclusividade', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Originais com tags e QR code', 'grifes-luxe' ); ?></span></div></li>
		<li><?php echo grifes_luxe_icon( 'chat', 24 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><div><strong><?php esc_html_e( 'Atendimento', 'grifes-luxe' ); ?></strong><span><?php esc_html_e( 'Personalizado pelo WhatsApp', 'grifes-luxe' ); ?></span></div></li>
	</ul>
</section>

<?php if ( $grifes_banners ) : ?>
<section class="gl-cats" aria-label="<?php esc_attr_e( 'Categorias', 'grifes-luxe' ); ?>">
	<?php foreach ( array_slice( $grifes_banners, 0, 3 ) as $b ) : ?>
		<?php
		$upcoming = ! empty( $b['upcoming'] );
		$tag      = $upcoming ? 'div' : 'a';
		?>
		<<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> class="gl-cat<?php echo $upcoming ? ' is-upcoming' : ''; ?>"<?php echo $upcoming ? '' : ' href="' . esc_url( $b['url'] ) . '"'; ?>>
			<div class="gl-cat__body">
				<h3 class="gl-cat__title"><?php echo esc_html( $b['label'] ); ?></h3>
				<p class="gl-cat__text">
					<?php
					if ( $upcoming ) {
						echo esc_html( $grifes_banner_text[ $b['key'] ] ?? '' );
					} elseif ( isset( $grifes_banner_text[ $b['key'] ] ) ) {
						echo esc_html( $grifes_banner_text[ $b['key'] ] );
					} else {
						/* translators: %d: number of products */
						printf( esc_html( _n( '%d peça disponível', '%d peças disponíveis', $b['count'], 'grifes-luxe' ) ), (int) $b['count'] );
					}
					?>
				</p>
				<span class="gl-cat__btn"><?php echo $upcoming ? esc_html__( 'Em breve', 'grifes-luxe' ) : esc_html__( 'Ver coleção', 'grifes-luxe' ); ?><?php echo $upcoming ? '' : grifes_luxe_icon( 'arrow-r', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
			</div>
			<div class="gl-cat__media">
				<?php if ( $upcoming || ! $b['image'] ) : ?>
					<span class="gl-cat__placeholder" aria-hidden="true"><?php echo grifes_luxe_icon( $grifes_dept_icons[ $b['key'] ] ?? 'gem', 44 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<?php else : ?>
					<?php echo wp_get_attachment_image( $b['image'], 'medium_large', false, array( 'loading' => 'lazy', 'sizes' => '(max-width: 767px) 50vw, 16vw', 'alt' => '' ) ); ?>
				<?php endif; ?>
			</div>
		</<?php echo $tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>>
	<?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ( $grifes_featured ) : ?>
<div class="gl-showrow<?php echo 'off' === $grifes_look_mode ? ' gl-showrow--full' : ''; ?>">
	<section class="gl-featured" data-gl-rail data-gl-showcase aria-labelledby="gl-featured-title">
		<header class="gl-featured__head">
			<h2 class="gl-featured__title" id="gl-featured-title"><?php esc_html_e( 'Destaques da Coleção', 'grifes-luxe' ); ?></h2>
			<div class="gl-featured__tools">
				<a class="gl-link" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver todos os produtos', 'grifes-luxe' ); ?><?php echo grifes_luxe_icon( 'arrow-r', 14 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
				<button type="button" class="gl-railbtn" data-gl-rail-prev aria-label="<?php esc_attr_e( 'Anterior', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-l', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
				<button type="button" class="gl-railbtn" data-gl-rail-next aria-label="<?php esc_attr_e( 'Próximo', 'grifes-luxe' ); ?>"><?php echo grifes_luxe_icon( 'arrow-r', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
			</div>
		</header>
		<?php
		wc_setup_loop( array( 'columns' => 5, 'name' => 'grifes-featured' ) );
		echo '<ul class="products gl-rail__track">';
		foreach ( $grifes_featured as $p ) {
			$GLOBALS['post'] = get_post( $p->get_id() ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			setup_postdata( $GLOBALS['post'] );
			$GLOBALS['grifes_luxe_card_groups'] = $grifes_groupof[ $p->get_id() ] ?? array();
			wc_get_template_part( 'content', 'product' );
		}
		unset( $GLOBALS['grifes_luxe_card_groups'] );
		echo '</ul>';
		wp_reset_postdata();
		wc_reset_loop();
		?>
	</section>

	<?php if ( 'off' !== $grifes_look_mode ) : ?>
		<aside class="gl-look<?php echo 'preview' === $grifes_look_mode ? ' is-preview' : ''; ?>" aria-labelledby="gl-look-title">
			<?php if ( 'preview' === $grifes_look_mode ) : ?>
				<span class="gl-look__flag"><?php esc_html_e( 'Prévia local · não publicado', 'grifes-luxe' ); ?></span>
			<?php endif; ?>
			<div class="gl-look__media" aria-hidden="true">
				<?php
				$look_imgs = 'live' === $grifes_look_mode
					? array_map( static fn( $id ) => (int) get_post_thumbnail_id( $id ), array_slice( $grifes_accessories, 0, 2 ) )
					: array_slice( array_map( $grifes_img, $grifes_newest ), 4, 2 );
				foreach ( array_filter( $look_imgs ) as $img ) {
					echo '<span>' . wp_get_attachment_image( $img, 'medium', false, array( 'loading' => 'lazy', 'alt' => '' ) ) . '</span>';
				}
				?>
			</div>
			<div class="gl-look__body">
				<h2 class="gl-look__title" id="gl-look-title"><?php esc_html_e( 'Complete o look', 'grifes-luxe' ); ?></h2>
				<?php if ( 'live' === $grifes_look_mode ) : ?>
					<p><?php esc_html_e( 'Bolsas e óculos para combinar com a sua jaqueta.', 'grifes-luxe' ); ?></p>
					<a class="gl-btn gl-btn--gold gl-btn--sm" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver acessórios', 'grifes-luxe' ); ?></a>
				<?php else : ?>
					<p><?php esc_html_e( 'Em breve, bolsas e óculos para combinar com a sua jaqueta.', 'grifes-luxe' ); ?></p>
					<a class="gl-btn gl-btn--gold gl-btn--sm" href="<?php echo esc_url( grifes_luxe_shop_url() ); ?>"><?php esc_html_e( 'Ver jaquetas', 'grifes-luxe' ); ?></a>
				<?php endif; ?>
			</div>
		</aside>
	<?php endif; ?>
</div>
<?php endif; ?>

<?php
/* ---------- How to buy + brands + contact: facts of the store's setup only (sizes, EnvioEcom by CEP, Mercado Pago Pix/card). ---------- */
$grifes_home_brands = grifes_luxe_brands();
$grifes_contact_url = grifes_luxe_page_url( 'contato' );
?>
<section class="gl-guide" aria-labelledby="gl-guide-title">
	<div class="gl-guide__steps">
		<h2 class="gl-guide__title" id="gl-guide-title"><?php esc_html_e( 'Como comprar', 'grifes-luxe' ); ?></h2>
		<ol>
			<li><span>1</span><div><strong><?php esc_html_e( 'Escolha a peça', 'grifes-luxe' ); ?></strong><p><?php esc_html_e( 'Navegue pela coleção ou busque pela marca.', 'grifes-luxe' ); ?></p></div></li>
			<li><span>2</span><div><strong><?php esc_html_e( 'Selecione o tamanho', 'grifes-luxe' ); ?></strong><p><?php esc_html_e( 'E adicione à sacola.', 'grifes-luxe' ); ?></p></div></li>
			<li><span>3</span><div><strong><?php esc_html_e( 'Informe o CEP', 'grifes-luxe' ); ?></strong><p><?php esc_html_e( 'O endereço é preenchido e o frete é calculado.', 'grifes-luxe' ); ?></p></div></li>
			<li><span>4</span><div><strong><?php echo esc_html( grifes_luxe_offers_boleto() ? __( 'Pague com Pix, cartão ou boleto', 'grifes-luxe' ) : __( 'Pague com Pix ou cartão', 'grifes-luxe' ) ); ?></strong><p><?php esc_html_e( 'Pagamento pelo Mercado Pago.', 'grifes-luxe' ); ?></p></div></li>
		</ol>
	</div>
	<div class="gl-guide__side">
		<?php if ( $grifes_home_brands ) : ?>
			<h2 class="gl-guide__title"><?php esc_html_e( 'Marcas', 'grifes-luxe' ); ?></h2>
			<ul class="gl-guide__brands">
				<?php foreach ( $grifes_home_brands as $brand ) : ?>
					<li><a href="<?php echo esc_url( get_term_link( $brand ) ); ?>"><?php echo esc_html( $brand->name ); ?><small><?php echo (int) $brand->count; ?></small></a></li>
				<?php endforeach; ?>
			</ul>
		<?php endif; ?>
		<?php if ( $grifes_contact_url ) : ?>
			<a class="gl-guide__help" href="<?php echo esc_url( $grifes_contact_url ); ?>">
				<?php echo grifes_luxe_icon( 'chat', 22 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><strong><?php esc_html_e( 'Ficou com alguma dúvida?', 'grifes-luxe' ); ?></strong><?php esc_html_e( 'Fale com o atendimento', 'grifes-luxe' ); ?></span>
				<?php echo grifes_luxe_icon( 'arrow-r', 16 ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</a>
		<?php endif; ?>
	</div>
</section>

<?php
get_footer();
