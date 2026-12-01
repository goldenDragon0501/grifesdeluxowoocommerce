<?php
/**
 * CLIENT PREVIEW – concept selector page at /conceitos/ (Brazilian Portuguese).
 * Lets the client watch and compare the three home-intro concepts. Uses only real catalog photos.
 */
if ( ! defined( 'ABSPATH' ) || ! defined( 'GRIFES_PREVIEW' ) ) {
	return;
}

add_action(
	'template_redirect',
	static function () {
		$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( 'conceitos' !== $path ) {
			return;
		}
		status_header( 200 );
		nocache_headers();

		$img = static function ( int $product_id, string $size = 'large' ): string {
			$p = function_exists( 'wc_get_product' ) ? wc_get_product( $product_id ) : null;
			return ( $p && 'publish' === $p->get_status() && $p->get_image_id() ) ? (string) wp_get_attachment_image_url( $p->get_image_id(), $size ) : '';
		};
		$ring = array();
		foreach ( wc_get_products( array( 'status' => 'publish', 'limit' => 6, 'orderby' => 'date', 'order' => 'DESC' ) ) as $p ) {
			if ( $p->get_image_id() && count( $ring ) < 3 ) {
				$ring[] = (string) wp_get_attachment_image_url( $p->get_image_id(), 'medium_large' );
			}
		}
		$theme   = get_stylesheet_directory_uri();
		$fonts   = $theme . '/assets/fonts/';
		$concept = array(
			'a' => array( 'Vitrine Dourada', 'Uma peça real da coleção surge em um arco dourado em 3D, com halo de luz e reflexo. A coroa se forma, o nome Grifes de Luxo aparece letra por letra em ouro e o convite “Entrar na loja” se ilumina.', 'Elegante e clássica · foco em uma peça' ),
			'b' => array( 'Editorial', 'Como um filme de moda: as faixas de cinema se abrem e fotos reais da peça passam em cortes de câmera — vista completa, gola de pelo, detalhe do punho — ao lado da tipografia editorial.', 'Cinematográfica · conta a história de uma peça' ),
			'c' => array( 'Galeria 3D', 'Várias peças reais da coleção giram em uma galeria circular em 3D sobre um piso iluminado, com a marca no alto e o convite logo abaixo.', 'Moderna e dinâmica · mostra a variedade da loja' ),
		);
		$visual = array( 'a' => $img( 702 ), 'b' => $img( 707 ), 'c' => $ring[0] ?? '' );
		?><!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#062D24">
<title>Conceitos de abertura · Grifes de Luxo</title>
<style>
@font-face{font-family:"Cormorant Garamond";font-weight:500;font-display:swap;src:url(<?php echo esc_url( $fonts . 'cormorant-garamond-latin-500-normal.woff2' ); ?>) format("woff2")}
@font-face{font-family:"Cormorant Garamond";font-weight:600;font-display:swap;src:url(<?php echo esc_url( $fonts . 'cormorant-garamond-latin-600-normal.woff2' ); ?>) format("woff2")}
@font-face{font-family:"Cormorant Garamond";font-style:italic;font-weight:400;font-display:swap;src:url(<?php echo esc_url( $fonts . 'cormorant-garamond-latin-400-italic.woff2' ); ?>) format("woff2")}
@font-face{font-family:"Jost";font-weight:300;font-display:swap;src:url(<?php echo esc_url( $fonts . 'jost-latin-300-normal.woff2' ); ?>) format("woff2")}
@font-face{font-family:"Jost";font-weight:400;font-display:swap;src:url(<?php echo esc_url( $fonts . 'jost-latin-400-normal.woff2' ); ?>) format("woff2")}
@font-face{font-family:"Jost";font-weight:500;font-display:swap;src:url(<?php echo esc_url( $fonts . 'jost-latin-500-normal.woff2' ); ?>) format("woff2")}
:root{--em:#062D24;--forest:#041F19;--em2:#10483A;--gold:#C5A059;--champ:#E5CF9A;--ivory:#FAF7EF}
*{box-sizing:border-box}
html{-webkit-text-size-adjust:100%}
body{margin:0;min-height:100vh;background:radial-gradient(ellipse 70% 50% at 50% 0%,rgba(16,72,58,.9),transparent 70%),var(--forest);color:var(--ivory);font:300 16px/1.6 "Jost",Arial,sans-serif;-webkit-font-smoothing:antialiased}
.wrap{max-width:1200px;margin:0 auto;padding:clamp(28px,5vw,56px) 16px 48px}
header{text-align:center}
.logo{width:min(300px,72vw);height:auto}
.kicker{margin:22px 0 6px;color:var(--gold);font-size:12px;font-weight:500;letter-spacing:.32em;text-transform:uppercase}
h1{margin:0;font:500 clamp(32px,5vw,52px)/1.08 "Cormorant Garamond",Georgia,serif;color:var(--ivory)}
h1 em{font-weight:400;color:var(--champ)}
.lead{max-width:640px;margin:14px auto 0;color:rgba(250,247,239,.82)}
.grid{display:grid;gap:22px;margin-top:clamp(28px,4vw,44px)}
@media(min-width:860px){.grid{grid-template-columns:repeat(3,1fr)}}
.card{display:flex;flex-direction:column;border:1px solid rgba(197,160,89,.32);border-radius:10px;overflow:hidden;background:linear-gradient(180deg,rgba(6,45,36,.85),rgba(4,31,25,.95));box-shadow:0 24px 48px -30px rgba(0,0,0,.8);transition:transform .35s cubic-bezier(.22,.61,.36,1),border-color .35s}
.card:hover{transform:translateY(-4px);border-color:rgba(229,207,154,.7)}
.vis{position:relative;aspect-ratio:16/10;overflow:hidden;background:radial-gradient(ellipse at 50% 45%,#10483A,#041F19 75%)}
.vis img{display:block}
.letter{position:absolute;left:14px;top:14px;z-index:2;display:grid;place-items:center;width:42px;height:42px;border-radius:50%;background:linear-gradient(180deg,#F6E7BF,#C5A059 60%,#A9843F);color:var(--forest);font:600 22px/1 "Cormorant Garamond",serif;box-shadow:0 6px 14px -6px rgba(0,0,0,.6)}
.v-a img{position:absolute;left:50%;top:10%;height:86%;aspect-ratio:3/4;transform:translateX(-50%);object-fit:cover;border-radius:50% 50% 6px 6px/36% 36% 6px 6px;box-shadow:0 0 0 1px rgba(229,207,154,.6),0 18px 30px -12px rgba(0,0,0,.7)}
.v-a::before{content:"";position:absolute;left:50%;top:50%;width:68%;aspect-ratio:1;transform:translate(-50%,-50%);border:1px solid rgba(229,207,154,.4);border-radius:50%}
.v-b img{position:absolute;inset:0;width:62%;height:100%;object-fit:cover;clip-path:polygon(0 0,100% 0,84% 100%,0 100%)}
.v-b::after{content:"";position:absolute;left:0;top:0;width:62%;height:100%;clip-path:polygon(calc(100% - 1px) 0,calc(100% + 2px) 0,calc(84% + 2px) 100%,calc(84% - 1px) 100%);background:linear-gradient(180deg,#F6E7BF,#8A6A2F)}
.v-b .bars{position:absolute;left:0;right:0;height:9%;background:#000}.v-b .bars.t{top:0}.v-b .bars.b{bottom:0}
.v-b .word{position:absolute;right:7%;top:38%;font:600 clamp(20px,2.2vw,28px)/1 "Cormorant Garamond",serif;color:var(--champ)}
.v-c{perspective:700px}
.v-c img{position:absolute;top:16%;height:70%;aspect-ratio:3/4.3;object-fit:cover;border-radius:50% 50% 5px 5px/30% 30% 5px 5px;box-shadow:0 0 0 1px rgba(229,207,154,.55),0 14px 24px -12px rgba(0,0,0,.7)}
.v-c img:nth-child(2){left:50%;transform:translateX(-50%) translateZ(40px);z-index:2}
.v-c img:nth-child(3){left:8%;transform:rotateY(38deg)}
.v-c img:nth-child(4){right:8%;transform:rotateY(-38deg)}
.body{display:flex;flex-direction:column;flex:1;padding:20px 22px 22px}
h2{margin:0;font:600 28px/1.1 "Cormorant Garamond",Georgia,serif;color:var(--champ)}
.tag{margin:4px 0 10px;color:var(--gold);font-size:12px;font-weight:500;letter-spacing:.14em;text-transform:uppercase}
.body p{margin:0 0 18px;font-size:15px;color:rgba(250,247,239,.8)}
.btn{margin-top:auto;display:inline-flex;align-items:center;justify-content:center;gap:10px;min-height:48px;padding:0 24px;border-radius:999px;background:linear-gradient(180deg,#F6E7BF,#DDBE78 36%,#C5A059 58%,#A9843F);color:var(--forest);font-weight:500;font-size:13px;letter-spacing:.2em;text-transform:uppercase;text-decoration:none;box-shadow:inset 0 1px 0 rgba(255,255,255,.7),0 3px 0 #7d5e27,0 12px 22px -10px rgba(0,0,0,.6);transition:filter .2s,transform .2s}
.btn:hover{filter:brightness(1.06);transform:translateY(-1px)}
.btn:focus-visible,.link:focus-visible{outline:2px solid var(--champ);outline-offset:4px}
.steps{max-width:760px;margin:40px auto 0;padding:22px 24px;border:1px solid rgba(197,160,89,.25);border-radius:10px;background:rgba(6,45,36,.5);font-size:15px;color:rgba(250,247,239,.82)}
.steps h3{margin:0 0 8px;font:600 22px/1.2 "Cormorant Garamond",serif;color:var(--champ)}
.steps ol{margin:0;padding-left:20px}.steps li{margin:4px 0}
.foot{margin-top:28px;text-align:center}
.link{color:var(--champ);text-decoration:underline;text-underline-offset:4px}
.note{margin-top:14px;font-size:12px;color:rgba(250,247,239,.5)}
@media (prefers-reduced-motion:reduce){.card,.btn{transition:none}}
</style>
</head>
<body>
<div class="wrap">
	<header>
		<img class="logo" src="<?php echo esc_url( $theme . '/assets/img/logo-grifes.webp' ); ?>" width="900" height="189" alt="Grifes de Luxo">
		<p class="kicker">Prévia para aprovação</p>
		<h1>Olá, Flavia! Escolha a <em>abertura</em> do site</h1>
		<p class="lead">Preparamos três animações de abertura para a página inicial. Cada uma dura cerca de 5 segundos e termina entrando na loja. Assista às três e nos diga qual prefere.</p>
	</header>

	<main class="grid">
		<?php foreach ( $concept as $k => $c ) : ?>
			<article class="card">
				<div class="vis v-<?php echo esc_attr( $k ); ?>" aria-hidden="true">
					<span class="letter"><?php echo esc_html( strtoupper( $k ) ); ?></span>
					<?php if ( 'a' === $k && $visual['a'] ) : ?>
						<img src="<?php echo esc_url( $visual['a'] ); ?>" alt="" loading="lazy">
					<?php elseif ( 'b' === $k && $visual['b'] ) : ?>
						<span class="bars t"></span><img src="<?php echo esc_url( $visual['b'] ); ?>" alt="" loading="lazy"><span class="word">Grifes de Luxo</span><span class="bars b"></span>
					<?php elseif ( 'c' === $k ) : ?>
						<?php foreach ( array_slice( array_merge( array_slice( $ring, 1, 1 ), array_slice( $ring, 0, 1 ), array_slice( $ring, 2, 1 ) ), 0, 3 ) as $u ) : ?>
							<img src="<?php echo esc_url( $u ); ?>" alt="" loading="lazy">
						<?php endforeach; ?>
					<?php endif; ?>
				</div>
				<div class="body">
					<h2>Conceito <?php echo esc_html( strtoupper( $k ) ); ?> · <?php echo esc_html( $c[0] ); ?></h2>
					<p class="tag"><?php echo esc_html( $c[2] ); ?></p>
					<p><?php echo esc_html( $c[1] ); ?></p>
					<a class="btn" href="<?php echo esc_url( add_query_arg( array( 'intro' => '1', 'conceito' => $k ), home_url( '/' ) ) ); ?>">Assistir abertura <?php echo esc_html( strtoupper( $k ) ); ?> <span aria-hidden="true">→</span></a>
				</div>
			</article>
		<?php endforeach; ?>
	</main>

	<section class="steps">
		<h3>Como avaliar</h3>
		<ol>
			<li>Toque em <strong>Assistir abertura</strong> em cada conceito. Funciona no computador e no celular.</li>
			<li>Ao final, a animação entra na loja. Navegue à vontade pelas páginas e produtos.</li>
			<li>Para voltar a esta página, use o selo <strong>Prévia · Conceitos de abertura</strong> no canto inferior esquerdo.</li>
			<li>Depois, é só responder qual conceito prefere: <strong>A</strong>, <strong>B</strong> ou <strong>C</strong>.</li>
		</ol>
	</section>

	<p class="foot"><a class="link" href="<?php echo esc_url( add_query_arg( 'intro', '0', home_url( '/' ) ) ); ?>">Ver a loja sem a abertura</a></p>
	<p class="foot note">Ambiente de prévia privado: produtos, preços e fotos reais; pedidos, pagamentos e e-mails estão desativados.</p>
</div>
</body>
</html>
		<?php
		exit;
	},
	0
);
