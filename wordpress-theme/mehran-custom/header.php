<!doctype html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo('charset'); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="mss-skip-link" href="#main-content"><?php esc_html_e('Skip to content','mehran-custom'); ?></a>
<div class="mss-topline"><div class="mss-container"><span>Solar Inverter Repair · VFD Repair · Solar Installation</span><a href="https://wa.me/923029533395">WhatsApp: 0302-9533395</a></div></div>
<header class="mss-header">
  <div class="mss-container mss-header-inner">
    <a class="mss-brand" href="<?php echo esc_url(home_url('/')); ?>" aria-label="<?php bloginfo('name'); ?>">
      <?php if (has_custom_logo()) { the_custom_logo(); } else { ?><span class="mss-brand-mark">M</span><span class="mss-brand-copy"><strong>MEHRAN SOLAR</strong><small>SERVICE & INVERTER REPAIR</small></span><?php } ?>
    </a>
    <button class="mss-menu-toggle" type="button" aria-expanded="false" aria-controls="mss-primary-nav"><span></span><span></span><span></span><b class="screen-reader-text">Menu</b></button>
    <nav class="mss-nav" id="mss-primary-nav" aria-label="<?php esc_attr_e('Main navigation','mehran-custom'); ?>">
      <?php wp_nav_menu(array('theme_location'=>'primary','container'=>false,'menu_class'=>'mss-nav-list','fallback_cb'=>'mss_theme_fallback_menu')); ?>
      <a class="mss-nav-cta" href="https://wa.me/923029533395?text=Assalam%20o%20Alaikum%2C%20I%20need%20solar%20or%20inverter%20service">Get Service <span>↗</span></a>
    </nav>
  </div>
</header>
