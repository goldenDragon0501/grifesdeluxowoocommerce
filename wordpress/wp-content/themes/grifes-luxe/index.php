<?php
/**
 * Fallback template (blog posts, non-product search, other archives).
 */

defined( 'ABSPATH' ) || exit;

get_header();
?>
<section class="gl-pagehead">
	<div class="gl-container">
		<h1 class="gl-pagehead__title">
			<?php
			if ( is_search() ) {
				/* translators: %s: search query */
				printf( esc_html__( 'Resultados para “%s”', 'grifes-luxe' ), esc_html( get_search_query() ) );
			} elseif ( is_singular() ) {
				single_post_title();
			} else {
				echo esc_html( wp_strip_all_tags( get_the_archive_title() ?: get_bloginfo( 'name' ) ) );
			}
			?>
		</h1>
	</div>
</section>
<div class="gl-container gl-prose">
	<?php if ( have_posts() ) : ?>
		<?php
		while ( have_posts() ) :
			the_post();
			if ( is_singular() ) {
				the_content();
				continue;
			}
			?>
			<article <?php post_class( 'gl-entry' ); ?>>
				<h2 class="gl-entry__title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
				<?php the_excerpt(); ?>
			</article>
		<?php endwhile; ?>
		<?php the_posts_pagination(); ?>
	<?php else : ?>
		<p><?php esc_html_e( 'Nada encontrado.', 'grifes-luxe' ); ?></p>
	<?php endif; ?>
</div>
<?php
get_footer();
