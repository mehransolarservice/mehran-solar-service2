<?php
if (!defined('ABSPATH')) exit;

define('MSS_THEME_VERSION', '1.0.7');

function mss_theme_setup() {
    load_theme_textdomain('mehran-custom', get_template_directory() . '/languages');
    add_theme_support('title-tag');
    add_theme_support('post-thumbnails');
    add_theme_support('html5', array('search-form','comment-form','comment-list','gallery','caption','style','script'));
    add_theme_support('custom-logo', array('height'=>80,'width'=>260,'flex-height'=>true,'flex-width'=>true));
    add_theme_support('responsive-embeds');
    register_nav_menus(array(
        'primary' => __('Main Navigation','mehran-custom'),
        'footer' => __('Footer Navigation','mehran-custom'),
    ));
}
add_action('after_setup_theme','mss_theme_setup');

function mss_theme_assets() {
    wp_enqueue_style('mss-theme', get_stylesheet_uri(), array(), MSS_THEME_VERSION);
    wp_enqueue_style('mss-main', get_template_directory_uri() . '/assets/css/main.css', array('mss-theme'), MSS_THEME_VERSION);
    wp_enqueue_script('mss-main', get_template_directory_uri() . '/assets/js/main.js', array(), MSS_THEME_VERSION, true);
}
add_action('wp_enqueue_scripts','mss_theme_assets');

function mss_theme_excerpt_length($length) { return 24; }
add_filter('excerpt_length','mss_theme_excerpt_length', 99);

function mss_theme_body_classes($classes) {
    if (is_front_page()) $classes[] = 'mss-front-page';
    return $classes;
}
add_filter('body_class','mss_theme_body_classes');

function mss_theme_fallback_menu() {
    echo '<ul class="mss-nav-list">';
    foreach (array('Home'=>'/','About Us'=>'/about-us/','Services'=>'/services/','Solar Solutions'=>'/solar-system-installation-services/','Projects'=>'/projects/','Blog'=>'/blog/','Contact Us'=>'/contact-us/') as $label=>$path) {
        printf('<li><a href="%s">%s</a></li>', esc_url(home_url($path)), esc_html($label));
    }
    echo '</ul>';
}

function mss_theme_fallback_footer_menu() {
    echo '<ul class="mss-footer-links">';
    foreach (array('Blog'=>'/blog/','Contact Us'=>'/contact-us/','Privacy Policy'=>'/privacy-policy/','Terms & Conditions'=>'/terms-and-conditions/') as $label=>$path) {
        printf('<li><a href="%s">%s</a></li>', esc_url(home_url($path)), esc_html($label));
    }
    echo '</ul>';
}
