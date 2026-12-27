# Shared Database API — implementation contract

Status: design contract on feature branch; not deployed.
Canonical store: the existing live WordPress/MySQL database for mehransolarservice.com.
Transport: HTTPS JSON REST API hosted on the WordPress site. The Android APK must never contain MySQL credentials.

## Database rules
1. Keep WordPress core tables and all current WordPress data intact.
2. New business tables must use the active WordPress prefix plus `mss_` (for example `wp_mss_customers`); never create generic names such as `customers` or `jobs` in the WordPress schema.
3. Do not drop, rename, truncate, or overwrite legacy tables.
4. Legacy repair data (`wp_mrm_jobs`, 109 rows at audit time), quotations (`wp_msc_quotes`, 13 rows), and customer records (`wp_mrm_customers`, 3 rows) are source records to map. Migration must be idempotent and preserve source IDs in `legacy_source` / `legacy_id` columns. No migration is approved until field mapping and duplicate checks pass.
5. Store money as DECIMAL, dates in UTC in storage and render in Asia/Karachi. Preserve created/updated timestamps and original quotation rates.
6. Keep customer identities separate from staff identities. Staff roles remain owner, manager, technician. A customer must never inherit a staff role.

## API version 1 contract

Base: `https://mehransolarservice.com/wp-json/mss/v1`
All responses are JSON. All mutating requests require authentication, validation, rate limiting, and audit logging.

### Public/customer routes
- `GET /health` — API and schema version only; no secrets or table details.
- `GET /services` — published service catalogue.
- `POST /customer/register` — customer registration; returns no staff privileges.
- `POST /customer/login` — customer session/token.
- `POST /customer/bookings` — create a booking; validate phone, service, address, visit type and preferred time.
- `GET /customer/bookings` — current customer's bookings only.
- `GET /customer/jobs` — current customer's jobs and customer-visible status history only.
- `GET /customer/quotations` — current customer's quotations only.
- `POST /customer/quotations/{id}/decision` — approve/reject own quotation only.

### Staff routes
- `POST /staff/login` — authenticate against the approved staff identity source; do not silently reset or recreate staff accounts.
- `GET /staff/dashboard`
- `GET|POST /staff/bookings`
- `GET|POST /staff/jobs`
- `PATCH /staff/jobs/{id}` — role-aware assignment/status/diagnosis changes.
- `GET|POST /staff/quotations`
- `GET|POST /staff/inventory`
- `GET|POST /staff/payments`
- `GET|POST /staff/expenses`
- `GET /staff/reports`

Owner-only actions: staff account administration, sensitive settings, and exports. Technicians may only read/update assigned jobs and must not access customer financial reports. Managers may operate bookings, customers, jobs, quotations and inventory, but cannot manage owner accounts.

## Authentication/security
- Use short-lived access tokens and rotating refresh tokens; store only token hashes server-side.
- Passwords use PHP password_hash/password_verify (Argon2id where available).
- Enforce HTTPS, per-route authorization, input schemas, pagination limits, request throttling, and audit records.
- Do not expose email/password hashes, database credentials, private notes, or other customers' records.
- No SMS OTP is promised until a provider is configured. Initial account recovery must use a verified email or owner-managed reset flow.
- CORS allowlist must include the actual app web origin only if needed; native Android requests do not require permissive wildcard CORS.

## Required pre-deployment checks
- Confirm the live WordPress database name and active table prefix from the runtime, not from guesses.
- Take a fresh Hostinger backup immediately before migration.
- Confirm Manager's current staff accounts and role assignments and choose a safe credential migration/bridge. The Manager currently points at a separate test database; do not simply point it at WordPress because its generic table names collide with WordPress concepts.
- Build the namespaced schema in staging; compare before/after table counts.
- Write a dry-run legacy mapper; verify all 109 jobs, 13 quotations and 3 customers from the audit are accounted for without modifying source rows.
- Run automated authorization tests for owner, manager, technician and customer.
- Test create/update/read round-trips from website, Manager and Android against the same staging database.
- Only then request/perform live cutover with rollback plan.

## Current safety boundary
The 2026-12-27 audit was read-only. This feature branch contains planning only. No production code, live DB, live config, or customer record has been modified.
