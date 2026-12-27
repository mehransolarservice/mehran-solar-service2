# Mehran Solar Service Manager

Separate PHP/MySQL web app for `manager.mehransolarservice.com`.

## Deploy
Hostinger deploys the `web-app/` directory from the `main` branch. The existing WordPress site is not part of this deployment.

## First-time setup
1. In Hostinger hPanel, create a MySQL database and database user.
2. Open the app URL. Enter the database host, database name, username and password, then create the owner account.
3. Keep the owner password secure. The app stores database credentials in `storage/config.php`; `storage/.htaccess` blocks web access to that directory.

## Current modules
Dashboard, customer records, service bookings, repair job cards and status updates, parts inventory with low-stock indicator, and basic income/expense cashbook.

## Access and security
- Setup is available only until the database configuration is created. The installer creates the first owner account; it cannot be used to replace credentials later.
- All forms require a session-bound CSRF token. Sessions use strict mode, HTTP-only cookies, and same-site protection.
- The owner can create manager and technician accounts from the Team page and assign technicians to repair jobs.
- Managers can manage jobs, bookings, customers, inventory and cashbook entries. Only the owner can manage staff accounts.
- Technicians see only their assigned repair jobs and can update their statuses. Status changes are recorded with the acting user, time and optional note.

## Interface
The manager interface uses the brand's blue-and-solar-yellow palette, with a sidebar on desktop and bottom navigation on mobile. Dashboard cards, quick actions, forms, tables and login/setup screens are designed for clear navigation and common touch-screen use.

## Brand
The emblem and full wordmark vector assets, recreated to match the supplied logo reference, are stored in `web-app/assets/mehran-emblem.svg` and `web-app/assets/mehran-logo.svg`.

For the currently deployed feature-rich PHP app, keep its existing `index.php` and add this stylesheet after its inline `<style>` block in `<head>`:

```html
<link rel="stylesheet" href="assets/mehran-brand.css?v=1">
```

Upload `mehran-brand.css`, `mehran-logo.svg`, and `mehran-emblem.svg` together into the app's `assets/` directory. This applies the brand theme without replacing quotation, approval-link, or accounting features.

## Important
This remains an initial working MVP, not a complete production accounting system. Formal double-entry accounting, quotation PDFs/approval workflow, customer portals, file/photo uploads, automated notifications, account deactivation/password reset, and expanded audit/reporting still need implementation and production testing. Back up the database before deployment or upgrades. No lithium battery repair service is offered.