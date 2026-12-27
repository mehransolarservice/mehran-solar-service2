# Repair Manager security audit — 2026-12-27

## Scope and method

Read-only inspection of the live plugin source at:

- `wp-content/plugins/mehran-repair-manager/mehran-repair-manager-pro-.php`
- Version observed: 16.9.25
- Source length observed: 10,656 lines

No live files, settings, or database rows were changed during this audit.

## Confirmed findings

### 1. Job ownership is not enforced centrally

At lines 657–665:

- `mrm_jobs_scope_clause()` returns an empty SQL fragment.
- `mrm_user_can_access_job($job)` returns true for every job whenever the current account is a manager OR technician.
- Multiple detail, edit, print, AJAX and parts handlers rely on this helper.

Impact: a technician who can reach these handlers can access another technician's job by supplying its ID. The job list query already has a scope hook, but it currently does nothing.

### 2. Customer-wide AJAX endpoints bypass technician assignment scope

At lines 3852–3903, `mrm_search_customer()` searches the complete jobs table and returns customer name, phone and address. At lines 3906–4017, `mrm_get_customer_jobs()` searches all jobs and returns extensive job/customer data, including charges, paid amount, payment status, expense, profit-related fields, serial number, problem, notes and assigned technician. The latter checks only the broad `mrm_can_access_jobs()` capability and does not apply assignment scope or per-row ownership checks.

Impact: fixing only the job detail helper or list SQL would still leave customer search/history as a data disclosure path.

### 3. Dashboard notification queries are unscoped

`mrm_get_admin_notifications()` calls the scope helper, but because it currently returns an empty fragment, overdue and payment notifications are queried across all jobs. The notification dismiss AJAX action is also exposed to users with general job-view capability.

Impact: technician dashboard notifications can disclose cross-assignment job numbers, customer names, statuses and payment reminders unless the notification query is explicitly scoped.

### 4. Existing assignment model is text-based

The `mrm_jobs` table has `assigned_to varchar(100)`. The technician identity helper derives a display name from the WordPress user's display name, falling back to login. There is no durable WordPress user ID stored on the job assignment in the observed schema. A display name can be changed or duplicated, and free-text assignment is not a strong authorization identity.

### 5. Technician role lifecycle is inconsistent

The activation routine removes the `mrm_technician` role, while the authorization helper still detects that role slug or a `mrm_technician` capability. This means the role lifecycle and the authorization model are not aligned. Do not infer that technician authorization is safe merely because the role is removed during activation.

### 6. Existing capability gates are not uniform

The code uses separate gates for job view, edit, payment, inventory, reports and full manager access. Some customer endpoints use only `mrm_can_access_jobs()`; the analytics page checks `manage_repair_jobs`; some payment handlers use payment capability plus job ownership. Any central refactor must preserve these distinct business permissions rather than treating all logged-in staff as equivalent.


### 7. Notifications are active despite a stale disabled comment

A follow-up search found `mrm_get_admin_notifications()` is called by the menu badge and the dismiss-all AJAX handler. The source comment saying notifications are disabled is therefore stale. The notification builder returns overdue, payment, stuck-job, credit and ready-job data; its SQL appends the currently empty scope helper. The dismiss endpoint requires only broad job access and can dismiss arbitrary notification IDs in the current user's metadata.

Impact: notification data remains an active cross-assignment disclosure path and must be scoped before the new ownership model is enabled.

### 8. Customer registration requests are a separate unscoped dataset

The dashboard registration-request renderer queries up to 200 rows from `mrm_customer_requests` without a technician assignment filter. Its approval flow creates a new repair job and links it to the request. The main dashboard itself is gated by broad job access, so if technician access is restored without a separate manager-only request capability, technicians could view customer-submitted names, phone numbers, equipment and reported problems, and could reach the approval/rejection workflow.

Impact: registration requests must remain manager-only unless a separately designed intake permission is granted. A job assignment must not grant access to the global request inbox.

### 9. Existing technician assignment is not currently a secure active workflow

The assignment AJAX action currently returns the message that technician assignment was removed, while the job form still accepts a free-text assignment label. Technician save handling overwrites the label with the current display name but has no immutable user ID. The migration must restore assignment only through a manager-controlled user selector; free-text legacy labels cannot authorize access.

## Required implementation design

Do not apply a two-line display-name patch as the complete fix. Before enabling technician access in the new application shell or REST API:

1. Add a durable `assigned_user_id` field through a versioned, additive migration. Preserve the existing `assigned_to` text value for display/backward compatibility.
2. Add a manager-only assignment control that selects eligible WordPress staff users and writes both `assigned_user_id` and the legacy display label. Do not let a technician assign themselves to arbitrary jobs.
3. Centralize authorization helpers:
   - manager: all jobs;
   - technician: only jobs whose `assigned_user_id` equals the authenticated WordPress user ID;
   - read-only staff: only the capabilities explicitly granted, with assignment scope where applicable;
   - unknown/empty identity: deny by default.
4. Apply the same scope to every query that returns job or customer data, including list, dashboard counts, notifications, customer search/history, exports, reports, print views, job parts and every REST route.
5. For every direct job-ID operation, load the job and call the centralized ownership check before reading sensitive fields or changing data.
6. Keep payment, inventory, reporting, export, delete, bulk update and settings actions behind their dedicated capabilities. A job-assignment match alone must never grant these capabilities.
7. Add automated tests for manager, Technician A, Technician B, read-only staff, empty identity, forged job IDs, customer search/history, notifications, export, print, parts, and all REST methods.
8. Test on staging with separate WordPress accounts and deliberately assigned sample jobs. Confirm denied responses do not leak record contents.
9. Preserve existing rows and quote data. Do not create a second jobs/customer system or write to the live database during development.

## Release gate

The technician workspace and staff API must remain disabled until the above controls pass staging tests. A static PHP lint pass is not proof of runtime authorization safety.

The earlier display-name-only code sketch in `SECURITY-HARDENING.md` is not a complete remediation and must not be used alone.


## Additional source-path verification

A second read-only pass confirmed the following implementation details:

- The jobs table is created with `assigned_to varchar(100)` only; the observed schema has no `assigned_user_id` field.
- The legacy `mrm_maybe_upgrade_db()` migration is gated by the single `mrm_schema_version` option and currently returns early at schema version 15.0.0. A new ownership migration must use a higher, separately tracked version and be idempotent; it must not rerun the existing token-normalization work on every request.
- The job-save routine accepts the free-text `assigned_to` field from the submitted form. For technician accounts it overwrites that label with the current display name, but does not persist a WordPress user ID. This confirms that a display-name comparison cannot provide reliable ownership.
- The customer search endpoint fetches candidates from the full jobs table. Customer-history builds its response HTML and embeds extensive row fields before any per-job ownership check; authorization must be applied in SQL before rows are selected, not merely after rendering.
- The dashboard print path and the early print handler both rely on `mrm_user_can_access_job()`. Correcting that one helper is necessary but not sufficient because customer search/history and aggregate/report queries are separate paths.
- The registration-request review handler creates a job and links it to the original request. Any future assignment migration must preserve this existing linked-job workflow and must not create a parallel request-to-job conversion path.
- CSV export is currently restricted to full managers. That gate must remain independent from technician job ownership and must not be weakened by the new assignment capability.

## Safer migration and assignment sequence

1. Add nullable unsigned bigint `assigned_user_id` to the existing `mrm_jobs` table using a versioned, idempotent migration. Keep `assigned_to` unchanged.
2. Do not automatically map legacy names to users when a name is ambiguous. Provide a manager-only reconciliation screen that shows unresolved legacy labels and lets a manager explicitly select a WordPress user.
3. Update the manager job form to save both the selected user ID and a display label derived from that WordPress user. Keep the custom free-text assignment option display-only until a real user is selected.
4. For technician edits, preserve the existing `assigned_user_id` and `assigned_to` values from the database; ignore any posted assignment fields. A technician must never be able to reassign a job by changing POST data.
5. Add a central helper that accepts a loaded job row and compares `assigned_user_id` with `get_current_user_id()`. Unknown IDs and unassigned jobs are denied to technicians by default.
6. Apply SQL scoping to list, customer search/history, notifications, dashboard totals, and all job-related aggregate queries. Keep manager-wide reports and exports behind their original dedicated capabilities.
7. Keep technician frontend/API access disabled until the complete handler inventory and staging test matrix pass.
