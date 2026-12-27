<?php get_header(); ?>
<main id="main-content" class="mss-container mss-content-area">
<?php if (have_posts()) : ?><div class="mss-post-grid"><?php while (have_posts()) : the_post(); ?><article <?php post_class('mss-post-card'); ?>><?php if (has_post_thumbnail()) : ?><a href="<?php the_permalink(); ?>"><?php the_post_thumbnail('large'); ?></a><?php endif; ?><div class="mss-post-meta"><?php echo esc_html(get_the_date()); ?></div><h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2><?php the_excerpt(); ?><a class="mss-read-more" href="<?php the_permalink(); ?>">Read article ↗</a></article><?php endwhile; ?></div><?php the_posts_pagination(); ?><?php else : ?><h1><?php esc_html_e('Nothing found','mehran-custom'); ?></h1><?php endif; ?>
</main>
<?php get_footer(); ?>
