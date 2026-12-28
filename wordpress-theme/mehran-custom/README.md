# Mehran Solar Service Custom Theme

A lightweight custom WordPress theme for the Mehran Solar Service website.

## Design and implementation
- Custom PHP templates, CSS and vanilla JavaScript; no page-builder dependency.
- Responsive layouts for mobile, tablet, laptop and desktop.
- Premium motion inspired by the reference site's animation feel only: staged hero entrance, scroll-triggered section reveals, subtle image depth and refined hover transitions; no copied layout or content.
- Motion respects the visitor's reduced-motion accessibility setting.
- WordPress-native menus, logo, posts, pages, archives, featured images and editor content.
- Homepage uses existing staging media uploads (checked against the staging uploads directory) and current service-page URL references; confirm each page permalink before launch.
- Existing WordPress posts, pages, plugins, database tables, Repair Manager and Solar Calculator remain untouched.
- No database migrations, plugin deactivation, or live-site changes are performed by this theme.

## Installation plan
1. Deploy this theme to staging only after confirming a fresh staging files + database backup.
2. Install/activate on staging, configure the Main Navigation and Footer Navigation menu locations, and set the intended static homepage.
3. Review all page templates, existing shortcodes/forms, links, media, responsive breakpoints, accessibility, SEO metadata and performance.
4. Do not activate on production until the owner has reviewed and approved staging.

## Media
The homepage currently references existing staging uploads in `wp-content/uploads/2026/11/`. Verify each image exists on staging before approval.
