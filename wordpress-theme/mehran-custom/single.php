<?php get_header(); ?>
<main id="main-content" class="mss-container mss-single-content">
<?php while (have_posts()) : the_post(); ?><article <?php post_class(); ?>><header class="mss-page-heading"><span class="mss-eyebrow"><?php echo esc_html(get_the_date()); ?> · MEHRAN SOLAR SERVICE</span><h1><?php the_title(); ?></h1></header><?php if (has_post_thumbnail()) : ?><div class="mss-page-featured"><?php the_post_thumbnail('full'); ?></div><?php endif; ?><div class="mss-entry-content"><?php the_content(); wp_link_pages(); ?></div><?php the_post_navigation(); ?></article><?php endwhile; ?>
</main>
<?php get_footer(); ?>
