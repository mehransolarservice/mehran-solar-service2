# Mehran Solar Service Manager

Separate PHP/MySQL web app for `manager.mehransolarservice.com`.

## Deploy
The connected manager app uses the `approved-design-reference` branch; its PHP app is in `web-app/` and the repository-root `index.php` forwards requests to it. The existing WordPress site is not part of this deployment.

## First-time setup
1. In Hostinger hPanel, create a MySQL database and database user.
2. Open the app URL. Enter the database host, database name, username and password, then create the owner account.
3. Keep the owner password secure. The app stores database credentials in `storage/config.php`; `storage/.htaccess` blocks web access to that directory.

## Current modules
Dashboard, customer records, service bookings, repair job cards and status updates, parts inventory, quotations with customer approval links, team accounts, cashbook, and a double-entry general ledger with trial balance, profit & loss, and balance sheet summaries.

## Important
New receipts and expenses saved from Manager Accounts are posted to the general ledger in the same database transaction. Historical cashbook entries are intentionally not imported because entries already posted manually could be duplicated; reconcile opening balances and older transactions before using reports as complete financial statements. Customer/supplier invoices, purchases, and balance allocation require migrations `001`–`003`; test those migrations on a database copy and back up production before applying them. No lithium battery repair service is offered.