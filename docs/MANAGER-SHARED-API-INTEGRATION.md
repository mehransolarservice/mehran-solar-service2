# Manager Shared API client

Status: read-only Website Data screen wired on the feature branch; not deployed.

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

The Manager's `Website Data` tab now accepts a separate WordPress staff login. It stores the bearer token only in the server-side PHP session and displays read-only repair jobs, quotations, customers and customer service requests from the website. The token is never placed in HTML, JavaScript, a browser-readable cookie, logs, or browser URLs. The existing local Manager login remains unchanged.

## Required next integration steps

1. Replace Manager's local email/password authentication only after an owner-approved mapping of current Manager staff to WordPress staff accounts. Do not silently create, reset, or delete accounts.
2. Store the API bearer token only in the server-side PHP session; regenerate the session after successful login and clear/revoke the token on logout.
3. The new Website Data tab reads canonical jobs and quotations from the API. Existing local Manager tabs still read their standalone database and must not be treated as synchronized yet.
4. Keep the existing UI screens while changing their data layer. Keep the local database configured only for a controlled transition/rollback; do not write new operational records to it once the shared API cutover occurs.
5. Do not enable technician job access until assignment rules are mapped and enforced server-side.
6. Do not enable customer login or booking writes until secure customer identity, ownership, validation, rate limits and audit logging are implemented.
7. Test against staging with owner, manager, technician and quote-only accounts before any production deployment.

## Current API coverage

Available in the companion WordPress plugin on the feature branch:
- staff login/profile/logout;
- manager read-only jobs;
- manager read-only quotations;
- manager read-only customers;
- manager read-only customer equipment/service requests.

Not yet available:
- create/update bookings or jobs;
- approve/reject customer service requests;
- technician-scoped job routes;
- customer registration/login or customer-owned records;
- quotation create/approve/reject/PDF operations;
- inventory, payment, expense, billing or reports.

## Safety boundary

This is a code-only feature-branch change. It is not deployed to the live Manager app, and the companion API plugin is not installed on WordPress. It does not change any live data or credentials. The existing Manager operational tabs remain on their existing separate database; only the new Website Data tab reads the WordPress API. A full shared-data cutover still requires write endpoints, role/ownership mapping, staging acceptance, backup and an approved deployment.