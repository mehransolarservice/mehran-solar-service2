<?php get_header(); ?>
<main id="main-content" class="mss-container mss-content-area">
  <header class="mss-page-heading">
    <span class="mss-eyebrow">MEHRAN SOLAR SERVICE</span>
    <h1><?php printf(esc_html__('Search results for: %s','mehran-custom'), '<span>' . esc_html(get_search_query()) . '</span>'); ?></h1>
    <?php get_search_form(); ?>
  </header>
  <?php if (have_posts()) : ?>
    <div class="mss-post-grid">
      <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class('mss-post-card'); ?>>
          <?php if (has_post_thumbnail()) : ?><a href="<?php the_permalink(); ?>"><?php the_post_thumbnail('large'); ?></a><?php endif; ?>
          <div class="mss-post-meta"><?php echo esc_html(get_the_date()); ?></div>
          <h2><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
          <?php the_excerpt(); ?>
          <a class="mss-read-more" href="<?php the_permalink(); ?>"><?php esc_html_e('Read more','mehran-custom'); ?> ↗</a>
        </article>
      <?php endwhile; ?>
    </div>
    <?php the_posts_pagination(); ?>
  <?php else : ?>
    <div class="mss-no-results"><h2><?php esc_html_e('No matching results found','mehran-custom'); ?></h2><p><?php esc_html_e('Try a different search phrase or contact our team for assistance.','mehran-custom'); ?></p><?php get_search_form(); ?></div>
  <?php endif; ?>
</main>
<?php get_footer(); ?>
