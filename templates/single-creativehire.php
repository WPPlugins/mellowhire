<?php
/**
 * The mellowhire job layout with the active theme's header and footer.
 */
defined( 'ABSPATH' ) || exit;

$mellowhire_block_theme = wp_is_block_theme();
if ( $mellowhire_block_theme ) :
    ?>
<!doctype html>
<html <?php language_attributes(); ?>>
<head>
    <meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>" />
    <meta name="viewport" content="width=device-width, initial-scale=1" />
    <?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<div class="wp-site-blocks">
    <?php block_header_area(); ?>
    <?php
else :
    get_header();
endif;
?>

<main class="creativehire-single">
    <?php while ( have_posts() ) : the_post(); ?>
        <article id="post-<?php the_ID(); ?>" <?php post_class( 'creativehire-article' ); ?>>
            <header class="creativehire-article__header">
                <h1 class="creativehire-article__title"><?php the_title(); ?></h1>
            </header>

            <div class="creativehire-article__content">
                <?php the_content(); ?>
            </div>
        </article>
    <?php endwhile; ?>
</main>

<?php if ( $mellowhire_block_theme ) : ?>
    <?php block_footer_area(); ?>
</div>
<?php wp_footer(); ?>
</body>
</html>
<?php else : ?>
    <?php get_footer(); ?>
<?php endif; ?>
