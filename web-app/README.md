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

## Important
This is an initial working MVP, not the final full accounting release. Formal double-entry accounting, quotation PDFs/approval workflow, technician/customer portals, file/photo uploads, automated notifications, granular permissions and expanded audit/reporting must be completed and tested before relying on it for full production operations. No lithium battery repair service is offered.