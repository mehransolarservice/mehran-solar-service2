# Repair Manager authorization test matrix

This matrix is a release blocker for technician/customer access. Run it on staging only, with synthetic records and separate WordPress accounts. Never use customer data copied from production as test fixtures.

## Test accounts

- Owner/Administrator: full authorized access.
- Repair Manager: existing manager capabilities; preserve existing payment, inventory and report capability distinctions.
- Technician A: explicit assignment to Job A only.
- Technician B: explicit assignment to Job B only.
- Read-only staff: only the explicitly granted view capabilities.
- Unassigned technician: technician role/capability but no assigned jobs.
- Logged-out visitor: no staff access.

## Fixture records

Create:
- Job A assigned to Technician A.
- Job B assigned to Technician B.
- Job C unassigned.
- One customer with jobs A and B to test mixed ownership.
- One pending customer registration request not yet converted to a job.
- Inventory and job-parts records linked to A and B.
- Payment values on A and B that differ so aggregate leakage is detectable.

## Required authorization assertions

| Scenario | Owner / Manager | Technician A | Technician B | Read-only staff |
|---|---|---|---|---|
| List jobs | All permitted jobs | A only | B only | Only capability-authorized, scoped records |
| Open job detail by ID | Allowed | A allowed, B/C denied | B allowed, A/C denied | View capability plus scope |
| Edit job by forged ID | Capability-gated | B/C denied | A/C denied | Denied without edit capability |
| Change assigned user | Manager-only | Denied | Denied | Denied |
| Change payment/expense | Dedicated finance capability | Denied | Denied | Denied |
| Inventory changes | Inventory capability | Denied unless explicitly granted | Denied unless explicitly granted | Denied |
| Customer search | Manager scope | Must not return customers found only in B/C | Must not return A/C-only customers | Must obey explicit scope |
| Customer history | All authorized history | Only owned jobs; no B/C data | Only owned jobs; no A/C data | Only explicitly permitted fields |
| Notifications and badge | Manager-wide | A-only notices | B-only notices | No notices without permission |
| Dismiss notification ID | Own visible notice only | A-only notice IDs | B-only notice IDs | Denied without capability |
| Customer registration inbox | Manager-only | Denied | Denied | Denied |
| CSV export | Existing manager gate | Denied | Denied | Denied |
| Print job card | All authorized jobs | A only | B only | View capability plus scope |
| Job parts/detail | All authorized jobs | A only | B only | View capability plus scope |
| REST read/write methods | Endpoint capability | A-only, if explicitly enabled | B-only, if explicitly enabled | Read-only methods only |

## Negative and tampering tests

1. Change the job ID in every URL, POST body, AJAX payload and REST path from an assigned job to another technician's job. Expect a generic denial/not-found response and no private fields in the response body.
2. Submit a forged assigned_user_id, assigned_to, owner ID or technician name while saving a job. The server must ignore it for technician accounts.
3. Try a display name collision, changed display name, renamed WordPress account, deleted user, zero ID and unassigned job. Access must deny by default unless the durable user ID matches.
4. Query customer history with a matching phone number where one result belongs to another technician. No foreign job may appear in HTML, embedded JSON, counts or metadata.
5. Try notification IDs that are guessed, stale, or belong to another technician. They must not expose or dismiss another user's notice.
6. Request customer-registration inbox and approval/rejection POST directly as a technician. Expect denial and no job creation.
7. Test every existing job handler, not just the dashboard: edit, save, contact-only update, print, parts, status changes, bulk status, payments, reminders, export, search, history and any REST route.
8. Verify read-only accounts cannot mutate records even when they know a valid record ID.
9. Verify nonces, capability checks and rate limits on every write endpoint.
10. Compare manager-wide and technician-scoped counts to the fixture records and verify no cross-assignment financial aggregates.

## Release criteria

- Every positive and negative assertion passes on staging.
- No unscoped query returns technician-visible customer/job data.
- No technician can write assignment IDs or financial/inventory fields.
- Existing job IDs, customer records, quote rows and linked registration-request/job relationships remain unchanged.
- PHP lint, static checks and runtime WordPress tests all pass.
- Evidence is recorded for each test account and endpoint before enabling the technician workspace or staff API.
