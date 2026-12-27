# Mehran Shared API (staging / feature branch only)

Version 0.1.0 is an API foundation for the Mehran Solar Service Android and standalone Manager clients.

## Current routes

Base URL after installation on a test/staging WordPress site:

`https://YOUR-STAGING-HOST/wp-json/mss/v1`

- `GET /health` — public API health/version only.
- `POST /staff/login` — authenticates existing WordPress staff accounts using `wp_authenticate()`; accepts JSON `username` and `password`; returns a random opaque Bearer token once.
- `GET /staff/me` — returns the authenticated staff account's basic identity and role slugs.
- `POST /staff/logout` — revokes the current token.
- `GET /manager/customers` — manager/admin-only, read-only paginated list from `{wp_prefix}mrm_customers`; returns only operational contact fields and omits internal username/phone lookup key.
- `GET /manager/customer-requests` — manager/admin-only, read-only paginated list from `{wp_prefix}mrm_customer_requests`; supports page/per_page, exact status, and search across customer/equipment fields.
- `GET /manager/jobs` — repair manager/admin-only, read-only paginated list from the existing `{wp_prefix}mrm_jobs` table. Supports `page`, `per_page` (1–50), exact `status`, and `search` over job number/customer name/phone. Returns selected operational fields only; it does not expose tracking tokens, internal expense notes, or payment ledger details.
- `GET /manager/quotes` — quotation-manager/admin-only, read-only paginated list from the existing `{wp_prefix}msc_quotes` table. Supports the same pagination, exact status filter, and search over quote number/customer name/phone. Returns the saved quote payload as `quote_details`, excluding server filesystem path keys; it does not rewrite historical quote data.

Staff token access is limited to Administrator, `manage_repair_jobs`, `mrm_view_jobs`, or `msc_manage_quotes`. Calculator-only accounts and customer accounts are not granted staff access. The jobs-list route is further restricted to Administrator or `manage_repair_jobs`; technician role slugs alone do not grant access. The quotes-list route is restricted to Administrator, `manage_repair_jobs`, or `msc_manage_quotes`. Tokens are stored as SHA-256 hashes in a new prefixed table `{wp_prefix}mss_api_tokens`; raw tokens are not stored. Tokens expire after seven days and can be revoked at logout.

## Important safety boundaries

- This plugin is not installed or activated on production by this repository change.
- Install and test only on a staging WordPress copy first.
- Do not point the standalone PHP Manager directly at the WordPress database.
- Do not put database credentials or long-lived secrets in the Android APK.
- Customer login is intentionally not implemented yet. The existing website customer portal authenticates with username + mobile number and has no password; that is not strong enough to reuse as an app API credential without a separate secure enrollment/password recovery design.
- The customers, customer service requests, jobs and quotations endpoints are read-only and manager-gated. No customer login, booking/job writes, request approval, payment, stock, or finance endpoints are exposed. Customer write routes require secure identity/ownership; technician access requires verified assignment-level scope.
- Do not edit the live Repair Manager plugin to add these routes. This companion plugin keeps the integration isolated and reversible.

## Activation

Upload this folder to the staging site's `wp-content/plugins/`, activate it in WordPress, then test the routes with HTTPS. Activation creates only the new token table; it does not modify existing repair jobs, customers, quotations, or WordPress users.

## Basic test sequence

1. `GET /wp-json/mss/v1/health`
2. `POST /wp-json/mss/v1/staff/login` with a staging staff account.
3. Use the returned token as `Authorization: Bearer <token>` for `GET /wp-json/mss/v1/staff/me`.
4. `POST /wp-json/mss/v1/staff/logout` with the same token.
5. Confirm the same token now receives HTTP 401.
6. With a Manager/Administrator token, verify `/manager/jobs`, `/manager/quotes`, `/manager/customers`, and `/manager/customer-requests` return paginated read-only records.
7. Confirm quote-only staff cannot read manager jobs/customers/requests, and technician accounts cannot obtain manager-wide data.
8. Confirm invalid credentials, customer accounts, and calculator-only accounts cannot obtain staff tokens.

Run PHP lint and WordPress REST integration tests before staging acceptance. This code has not yet been deployed or runtime-tested.
