<?php
/**
 * 無權限閱覽時使用的前台範本。
 *
 * @package Soleman_Post_Role_View
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header();
?>
<main id="primary" class="site-main soleman-prv-restricted-page">
	<article class="soleman-prv-restricted-article">
		<?php if ( get_the_title() ) : ?>
			<h1 class="soleman-prv-restricted-title"><?php echo esc_html( get_the_title() ); ?></h1>
		<?php endif; ?>
		<div class="soleman-prv-restricted">
			<?php esc_html_e( '無權限閱覽', 'soleman-post-role-view' ); ?>
		</div>
	</article>
</main>
<?php
get_footer();
