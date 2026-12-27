# Shared database integration audit

Audit date: 2026-12-27
Scope: read-only inspection of Hostinger configuration and database table counts.

## Verified current connections

- The live WordPress website `mehransolarservice.com` uses database `u459646286_jzQGU` (table prefix `wp_`).
- The Manager PHP app at `manager.mehransolarservice.com` currently reads `web-app/storage/config.php`, which points to `u459646286_MSSMgrTest`.
- Therefore, the live website and Manager app do **not** currently share the same MySQL database.
- Hostinger also lists a separate `u459646286_Manager` database and a staging database. Do not assume either is canonical.

## Existing data verified in the live WordPress database

Read-only query through the live WordPress bootstrap returned:

- `wp_mrm_jobs`: 109 rows
- `wp_msc_quotes`: 13 rows
- `wp_mrm_customers`: 3 rows
- `wp_posts`: 971 rows

The Manager app's current configured database contains WordPress-prefixed tables as well as its own generic Manager tables. Its generic `customers`, `bookings`, `jobs`, `quotations`, `parts`, `expenses`, and `payments` tables were empty at audit time; `users` had one row. This looks like a WordPress database copy used for Manager testing, not proof of a shared live database.

## Backups

Hostinger listed a manual database backup snapshot for `u459646286_jzQGU` created on 2026-12-27 at 05:08:11 UTC. More recent changes may exist after that snapshot, so create a fresh backup immediately before any schema/data migration.

## Integration direction

The user's requested canonical store is the live WordPress database. Preserve the existing WordPress tables and the 109 legacy repair jobs / 13 quotations. Add namespaced business tables or a controlled data layer; avoid generic table-name collisions and never overwrite WordPress core tables. Build and test in staging first.

The Android app should call authenticated server-side endpoints; never embed database credentials in the APK. The Manager PHP app must also be moved to the same canonical database through a supported secure connection/API, preserving current staff accounts and permissions.

## Safety status

This audit was read-only. No live files, database rows, schemas, credentials, or deployments were changed. Do not switch Manager's live database until schema mapping, staff-account handling, migration checks, rollback plan, and staging acceptance tests are complete.
