# Mehran Solar Service — Unified Repair Manager Plugin

This directory contains the application-style workspace layer for the existing
**Mehran Repair Manager Pro** plugin. It is not a competing Repair Manager and
does not create a second database.

## Integration point

Copy `includes/class-mrm-app-shell.php` into the existing plugin folder:

`wp-content/plugins/mehran-repair-manager/includes/class-mrm-app-shell.php`

Then load it once from the existing plugin's main PHP file, after the current
Repair Manager functions and hooks have been declared:

```php
require_once __DIR__ . '/includes/class-mrm-app-shell.php';
```

The module adds an Overview workspace screen and a branded navigation bar to
existing Repair Manager screens. It reads the existing `mrm_jobs`,
`mrm_inventory`, and `mrm_customer_requests` tables and uses existing
capabilities. It does not create or migrate tables.

## Safety notes

- This source is staged on the `feature/shared-database-api` branch only.
- Do not copy to the live website before a fresh staging backup and validation.
- The current legacy technician permission/scope logic must be corrected and
  tested before enabling technician-wide access to jobs, customers, or finance.
- Customer authentication must be strengthened before exposing write APIs.
- Solar quotations remain in the existing Solar Calculator data store; no quote
  rows are copied or duplicated by this module.
