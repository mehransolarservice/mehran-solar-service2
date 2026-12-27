# Security hardening gate

The live Repair Manager 16.9.25 source has multiple authorization and data-scope defects. A display-name-only patch is not a complete fix and must not be deployed.

The full read-only findings and required remediation design are maintained in:

- `docs/REPAIR-MANAGER-SECURITY-AUDIT-2026-12-27.md`

## Release rule

- Keep technician access to the new application shell and staff API disabled.
- Do not patch the live site during development.
- Do not use `assigned_to` display text as the sole authorization identity.
- Add a durable WordPress user ID assignment, preserve legacy assignment labels, and apply centralized per-job authorization to every list, detail, customer-history, notification, print, export, parts, and REST path.
- Preserve existing records and use additive, versioned migrations only.
- Validate with separate manager, Technician A, Technician B and read-only accounts on staging.
- A successful PHP lint or static test does not count as runtime authorization validation.

No staging or live runtime security test has yet been performed. The feature branch remains development-only.
