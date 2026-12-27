# Security hardening required before technician workspace access

The live Repair Manager source currently has a `mrm_jobs_scope_clause()` function
that returns an empty scope. The job filter already expects that function to
return an `AND assigned_to = %s` fragment for technicians, but the current
implementation does not enforce it. The app workspace must therefore remain
manager/administrator-only until this is corrected.

## Required replacement

Replace the existing function with:

```php
function mrm_jobs_scope_clause() {
    if (function_exists('mrm_is_technician_only') && mrm_is_technician_only()) {
        $name = trim((string) mrm_current_technician_name());
        if ($name === '') {
            return [' AND 1=0', []];
        }
        return [' AND assigned_to = %s', [$name]];
    }
    return ['', []];
}
```

Replace the job ownership check with:

```php
function mrm_user_can_access_job($job) {
    if (!$job) {
        return false;
    }
    if (function_exists('mrm_can_manage_all_jobs') && mrm_can_manage_all_jobs()) {
        return true;
    }
    if (function_exists('mrm_is_technician_only') && mrm_is_technician_only()) {
        $name = trim((string) mrm_current_technician_name());
        return $name !== ''
            && isset($job->assigned_to)
            && hash_equals($name, trim((string) $job->assigned_to));
    }
    return false;
}
```

The assignment name must match the technician's WordPress display name. If it
does not, the manager must correct the assignment or the user display name
before the technician can see that job. Do not silently fall back to all jobs.

## Validation required on staging

1. Manager can see all jobs.
2. Technician A sees only jobs assigned to Technician A.
3. Technician B cannot open Technician A's job by changing the job ID.
4. Technician AJAX filtering cannot reveal another technician's job.
5. Technician cannot access payment, ledger, reporting, export, or customer-wide
   records unless a separately reviewed capability explicitly grants it.
6. Empty technician display name returns no jobs.

Do not apply this patch to live until staging backup and tests pass.
