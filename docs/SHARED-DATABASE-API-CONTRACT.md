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
The 2026-12-27 production audit was read-only. The companion API and Manager client changes exist only on `feature/shared-database-api`; the API plugin has not been installed on staging or production. No live DB, live config, or customer record has been modified.


## Verified WordPress plugin discovery (2026-12-27)

A read-only inspection of the live WordPress plugin directory found the active-looking plugin source at:

`wp-content/plugins/mehran-repair-manager/mehran-repair-manager-pro-.php`

Its header identifies Mehran Repair Manager Pro version 16.9.25. The source creates and uses WordPress-prefixed tables through `$wpdb->prefix`, including `mrm_jobs`, `mrm_inventory`, `mrm_job_parts`, and `mrm_activity_log`. Its changelog explicitly says the old offline PWA/device sync API was removed in the online-only release. No `register_rest_route` or `rest_api_init` match was found in this plugin file during the targeted read-only search.

This changes the implementation approach:
1. Treat the live WordPress database and existing `wp_mrm_*` repair tables as the canonical source for repair-manager data. Do not create duplicate `mss_jobs` or re-import these rows into a second schema without a demonstrated need.
2. Build a separate, versioned companion WordPress API plugin under namespace `mss/v1`, initially on a feature branch and staging only. Avoid editing the 10,656-line live Repair Manager plugin directly.
3. The companion plugin should access existing Repair Manager data using the WordPress database layer, after exact schema/permission mapping is verified. Add new namespaced tables only for genuinely new entities (for example customer bookings or API refresh-token hashes) and only after schema review.
4. The standalone PHP Manager currently configured to a separate test database must become an API client. Its generic local tables must not be created against the WordPress database.
5. Android should call the same HTTPS API. Website customer forms, Android, and standalone Manager must all read/write the same canonical records through that API or existing WordPress plugin workflows.

The plugin source inspected shows the `mrm_jobs` schema fields beginning with job number, customer name/phone/address, device type, brand/model, serial number, problem, status, charges, payment status, received/estimated dates, assignment and audit fields. This is not a complete schema mapping. Do not implement writes until the full live table definitions, customer identity model, quotation source, and staff capability mapping have been inspected.

Safety: this discovery was read-only. No live plugin file, database row, database schema, or production configuration was changed.


## Verified quotation schema

A read-only inspection of the live Solar Calculator plugin source confirms that quotations are stored in the same WordPress database in `$wpdb->prefix . 'msc_quotes'`. The inspected schema includes: `id`, `created_at`, `quote_number`, `customer_name`, `phone`, `email`, `area`, `system_type`, `capacity_kw`, `estimated_total`, `quote_json`, `notes`, `status`, `admin_note`, and `status_updated`. The plugin assigns serials in the `MSS-00001` format based on existing IDs when blank.

The API must preserve the complete `quote_json` payload and historical totals/rates; it must not recalculate or overwrite old quotations when current catalogue prices change. Customer ownership/authorization for quote reads and decisions still needs to be mapped before exposing these records through an API.


## API implementation milestone 1 (feature branch only)

A standalone companion plugin scaffold now exists at `wordpress-api/mehran-shared-api/` on `feature/shared-database-api`. It does not modify the existing 16.9.25 Repair Manager plugin.

Implemented routes:
- `GET /wp-json/mss/v1/health`
- `POST /wp-json/mss/v1/staff/login`
- `GET /wp-json/mss/v1/staff/me`
- `POST /wp-json/mss/v1/staff/logout`

Staff login authenticates against existing WordPress staff users via `wp_authenticate()`, checks the existing Repair Manager staff role/capability allowlist, and excludes calculator-only users. It issues a random seven-day Bearer token and stores only its SHA-256 hash in a new prefixed table `{wp_prefix}mss_api_tokens`. Login attempts are throttled per login/IP. Logout revokes the token. The API returns only basic staff identity and role slugs.

The live plugin's customer account table schema was inspected: `wp_mrm_customers` contains username, name, phone, phone_key, address, email and timestamps, but no password/hash column. Existing customer login verifies username + mobile number. This is not sufficient to issue durable app/API credentials safely. Therefore customer API login is intentionally not implemented until a password/verified-email enrollment and recovery design is agreed and tested.

No jobs, customer records, quotations, inventory, payments or finance routes were exposed in milestone 1. These require complete ownership and permission mapping, especially technician job scoping and customer-to-job/quote ownership. The standalone Manager remains on its separate DB until it is refactored into an API client; it must not be pointed directly at the WordPress DB.

A GitHub Actions PHP lint workflow was added. First run failed because the external setup-php action could not be resolved; workflow was changed to use the runner's installed PHP. The subsequent run completed the PHP availability and lint steps successfully. This is syntax validation only, not WordPress runtime/security acceptance.

All changes are isolated to the Manager repository feature branch. Nothing has been installed on staging or production, and no live database/configuration was changed.


## Implementation milestone 2: manager jobs read API

The live Repair Manager source was inspected around its actual access gates. Current access checks are:
- `mrm_can_access_jobs()`: Administrator, `manage_repair_jobs`, or `mrm_view_jobs`.
- `mrm_can_manage_all_jobs()`: `manage_repair_jobs` or Administrator.
- The current source's `mrm_is_technician_only()` checks a legacy role slug/capability, but the role setup code removes/recreates legacy roles and the current job-scope clause is not a reliable technician-specific restriction.

For safety, the companion API staff token allowlist was narrowed to the live job-view capabilities (Administrator, `manage_repair_jobs`, or `mrm_view_jobs`). The first jobs endpoint is further restricted to Administrator / `manage_repair_jobs`, not technician or generic view-only accounts.

Added read-only `GET /wp-json/mss/v1/manager/jobs`:
- reads the existing `{wp_prefix}mrm_jobs` table only;
- pagination with page and per_page capped at 50;
- optional exact status filter and search across job number, customer name, and phone;
- returns an explicit selected column list; does not expose tracking tokens, expense descriptions, payment notes, or ledger internals;
- no writes or state changes.

This is deliberately a narrow manager-only first data endpoint. Do not open technician or customer job access until their record-level ownership/assignment rules are verified and tested. No quote, payment, stock, or mutation endpoints have been added.

The companion plugin PHP lint workflow is configured to run on the feature branch. Its last recorded run validated the earlier staff-auth-only code; the new jobs endpoint was committed after that run and still requires a fresh successful lint run and WordPress staging integration tests.


## Implementation milestone 3: quotation read API

Added read-only `GET /wp-json/mss/v1/manager/quotes` on the feature branch. It reads the existing `{wp_prefix}msc_quotes` table and supports page/per_page (capped at 50), exact status filter, and search over quote number, customer name, and phone. It returns saved quote details as a decoded `quote_details` object while omitting server filesystem path keys from the response only. The stored `quote_json`, historical total, status and rates are not changed.

Authorization is limited to Administrator, `manage_repair_jobs`, or `msc_manage_quotes`. The staff token allowlist includes `msc_manage_quotes` so a quote-only authorized staff account can authenticate, while repair-job listing still requires `manage_repair_jobs` / Administrator. The calculator-only role is still explicitly excluded from API staff login.

No quote create/update/approve/reject/PDF-download route has been exposed. Those require mapping the existing calculator plugin's nonce/capability workflow, PDF access controls, and customer ownership. No live data or configuration has been modified.


## Implementation milestone 4: manager customer read API

Added read-only `GET /wp-json/mss/v1/manager/customers` on the feature branch. It reads the existing `{wp_prefix}mrm_customers` table, requires the manager-level permission gate, supports pagination (maximum 50) and search by name, phone or email. The response includes only id, name, phone, address, email and timestamps; internal username and normalized phone lookup key are excluded.

The standalone Manager's feature-branch `Website Data` tab now reads repair jobs, quotations and customers through the HTTPS API client. It requires a separate authorized WordPress staff login, stores the bearer token only in the server-side PHP session, and renders these records read-only. Existing local Manager login and local operational tabs remain unchanged and still use the separate Manager database.

The Android Staff tab similarly reads jobs and quotations after WordPress staff login, with the token stored in Android encrypted storage. Neither client has write access yet. Customer login/booking, job mutation, quote decisions, inventory and finance endpoints remain blocked pending ownership, validation and role-scope work.

The Manager's PHP lint workflow passed after the shared records screen was added. The Android Dart static analysis passed; the release build for the new Staff screen is still running at the time of this update. These checks do not replace WordPress staging runtime tests.


## Implementation milestone 5: customer service request read API

Read-only inspection of the live Repair Manager plugin identified the existing `{wp_prefix}mrm_customer_requests` table. It stores customer equipment registration requests with customer_id, customer name/phone, device type, brand/model, capacity, serial number, problem, status, created/reviewed timestamps, linked job ID/number and cancellation fields. When a staff member approves a pending request in the existing plugin workflow, that workflow creates a new `mrm_jobs` record and links it to the request.

Added read-only `GET /wp-json/mss/v1/manager/customer-requests` on the feature branch. It requires manager-level authorization, supports pagination (maximum 50), exact status filtering and search by customer name/phone/equipment/model. It returns selected request fields only and does not approve, reject, delete, or mutate any request.

The Manager Website Data tab now displays service requests alongside repair jobs, quotations and customers. The Android Staff tab now has a third Requests section using the same API. Customer submission still depends on the existing website customer session and nonce; no mobile customer login or booking-write route has been opened. This avoids bypassing the existing customer ownership checks while their username-plus-mobile authentication model is being replaced with a stronger one.

The technician safeguards remain restrictive: the inspected live plugin's current `mrm_jobs_scope_clause()` returns no SQL scope restriction, so the companion API continues to withhold manager-wide jobs/customer requests from technician accounts. Technician API access must wait for verified assignment-level authorization.
