# Solar Calculator quotation integration contract

Read-only source inspection of the live Solar System Calculator plugin on 27 Dec 2026 confirmed that quotations are stored in the existing WordPress-prefixed table:

`{$wpdb->prefix}msc_quotes`

For this site the table is `wp_msc_quotes`.

## Confirmed columns

- `id` — primary key
- `created_at`
- `quote_number` — stable serial, format MSS-00001
- `customer_name`
- `phone`
- `email`
- `area`
- `system_type`
- `capacity_kw`
- `estimated_total`
- `quote_json` — longtext containing the detailed quotation payload
- `notes`
- `status`
- `admin_note`
- `status_updated`

Indexes observed: primary key on id; indexes on created_at, phone and status.

## Permission contract

The live Solar Calculator uses capability `msc_manage_calculator` for its admin menu. Do not use the guessed capability `msc_manage_quotes`. The application shell navigation has been corrected to use the actual capability.

The plugin also has a distinct `msc_manage_calculator` capability gate inside `user_can_manage_calculator()`; preserve that existing authorization logic.

## Integration rules

1. Read and display quotes directly from the existing `{$wpdb->prefix}msc_quotes` table.
2. Do not create a replacement quote table, import/copy rows, or generate duplicate quote serials.
3. Use prepared queries and paginate lists.
4. Display a safe summary from explicit columns. Parse `quote_json` only when a detail view requires it; treat it as untrusted stored content and escape all output.
5. Preserve existing quote status, admin_note, status_updated and quote_json. Any future write action must reuse the Solar Calculator's existing workflow handlers and capability checks rather than directly editing fields from a second module.
6. Keep supplier workflow state in its existing store; do not flatten supplier approval states into a new Repair Manager status.
7. Test with existing quotes across new, review, approved and rejected statuses. Verify PDF generation/download still uses the original plugin.
8. The app shell must not expose quote records to technicians or customer accounts unless a separately reviewed role policy explicitly grants access.

## Scope

This is a schema and integration contract based on source inspection. No quote rows were changed and no runtime query was executed against the live database. Runtime integration must be verified on staging before release.
