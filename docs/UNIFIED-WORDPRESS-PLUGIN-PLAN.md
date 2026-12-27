# Unified Mehran Solar Service WordPress Plugin Plan

## Decision

The WordPress Repair Manager is the primary business system. Pause further Android application feature development and stop expanding the separate standalone Manager application. Build the business workflows into one WordPress plugin experience.

This is a development direction only. It does not authorize deployment to the live website, destructive database changes, or deletion of the Android/standalone Manager repositories.

## Target architecture

- WordPress is the application host and canonical identity layer.
- The existing WordPress database remains the central database.
- Extend the existing Mehran Repair Manager plugin as the primary plugin rather than deploying a second competing Repair Manager.
- Use WordPress REST API endpoints within that plugin for any future Android/mobile client.
- Keep all database access server-side through WordPress APIs and $wpdb; never expose database credentials to browsers or APKs.
- Preserve WordPress users, current staff accounts, roles, capabilities, and existing repair records.

## Existing data to preserve and integrate

- Existing Repair Manager tables, including mrm_jobs, mrm_customers, mrm_customer_requests, mrm_inventory, mrm_job_parts, and mrm_activity_log.
- Existing quotation records in msc_quotes, currently associated with the Solar Calculator plugin.
- Existing WordPress pages, posts, media, and customer-facing website content.
- Do not duplicate existing jobs or quotations into new parallel tables. If schema consolidation is ever required, use an audited, reversible, idempotent migration with source IDs and row-count reconciliation.

## Planned plugin modules

1. Owner/Manager/Technician dashboard with capability-based access.
2. Customer records and customer portal.
3. Service requests, bookings, home visits, and job cards.
4. Repair workflow, diagnosis, technician assignment, status history, and activity log.
5. Good/Better/Best quotations, approval, printable/downloadable PDFs, and historical rate preservation.
6. Billing, invoices, receipts, payments, expenses, and cashbook.
7. Inventory, stock movements, job parts, and low-stock alerts.
8. Reports, business summaries, and audit logs.
9. Solar calculator and quotation integration.
10. Secure REST API for future Android access and controlled third-party integrations.

## Security and role rules

- Owner and Administrator retain full authorized access.
- Manager access is capability-based and limited to assigned business operations.
- Technician access must be restricted to explicitly assigned jobs; do not expose manager-wide customer or request lists.
- Customer access must enforce record ownership.
- Existing username-plus-mobile customer login is not sufficient for a new API credential. Implement verified email/password or another secure enrollment and recovery flow before enabling customer API writes.
- Do not claim SMS OTP is available until an SMS provider is configured.
- Use nonce/capability checks for browser actions, REST authentication and rate limiting for API routes, input validation, output escaping, and audit logs.

## Safe delivery sequence

1. Inventory the current live plugin code, tables, hooks, capabilities, and workflows.
2. Create and maintain a feature branch; do not edit live files directly.
3. Back up staging and install changes on staging only.
4. Extend the existing Repair Manager plugin in small modules, reusing existing tables and business logic.
5. Run PHP lint, WordPress runtime tests, permission tests, and data reconciliation.
6. Test Owner, Manager, Technician, and customer journeys with test accounts.
7. Obtain explicit approval before any live deployment.
8. Keep the Android project archived/paused, not deleted; revisit only after the WordPress system is stable.

## Current status and constraints

- A separate shared API companion-plugin scaffold exists on the feature branch only. It is not deployed or activated.
- The current Manager Website Data view and Android Staff view are read-only prototypes, not complete operational integrations.
- The standalone Manager database is separate from WordPress and must not be pointed directly at the WordPress database.
- No live or staging database changes are authorized by this plan.
- A fresh staging backup is required before staging deployment. The most recent Hostinger manual backup was at 2026-12-27 05:08:11 UTC; Hostinger's 24-hour manual-backup limit means the next manual backup should only be attempted after 2026-12-28 05:08:11 UTC.
- The plan does not claim any feature is complete until implemented and verified on staging.
