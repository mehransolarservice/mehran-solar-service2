# Manager Shared API client

Status: client foundation only; not wired into the Manager screens and not deployed.

## Purpose

The standalone Manager must become an HTTPS client of the canonical WordPress API. It must not connect its generic `users`, `customers`, `bookings`, `jobs`, `quotations`, `parts`, `expenses`, or `payments` tables to the WordPress database.

## Client

`web-app/lib/MehranSharedApiClient.php` provides:
- staff login against the existing WordPress staff identity;
- staff profile lookup;
- read-only manager jobs and quotations lists;
- token revocation on logout;
- HTTPS certificate verification, bounded timeouts, JSON responses, and no redirects;
- no database credentials and no local database connection.

The class currently keeps the bearer token private. Before wiring login into the UI, add a narrowly scoped token handoff to server-side PHP session code. Store it only in the server-side session. Never put it in HTML, JavaScript, cookies readable by JavaScript, logs, or browser URLs.

## Required next integration steps

1. Replace Manager's local email/password authentication only after an owner-approved mapping of current Manager staff to WordPress staff accounts. Do not silently create, reset, or delete accounts.
2. Store the API bearer token only in the server-side PHP session; regenerate the session after successful login and clear/revoke the token on logout.
3. Replace the local jobs and quotations data reads with API calls. Do not show local empty tables as though they are canonical records.
4. Keep the existing UI screens while changing their data layer. Keep the local database configured only for a controlled transition/rollback; do not write new operational records to it once the shared API cutover occurs.
5. Do not enable technician job access until assignment rules are mapped and enforced server-side.
6. Do not enable customer login or booking writes until secure customer identity, ownership, validation, rate limits and audit logging are implemented.
7. Test against staging with owner, manager, technician and quote-only accounts before any production deployment.

## Current API coverage

Available in the companion WordPress plugin on the feature branch:
- staff login/profile/logout;
- manager read-only jobs;
- manager read-only quotations.

Not yet available:
- create/update bookings or jobs;
- technician-scoped job routes;
- customer registration/login or customer-owned records;
- quotation create/approve/reject/PDF operations;
- inventory, payment, expense, billing or reports.

## Safety boundary

This is a code-only feature-branch change. It is not connected to the live Manager app, not installed in WordPress, and does not change any live data or credentials. The current standalone Manager remains on its existing separate database until the full API integration and staging acceptance are complete.