---
name: bug-hunt-areas-maintenance-cron-list
description: Bug hunt of Site Settings › Updates and maintenance, the Scheduled jobs row (2026-12-06): the job rows, the steps drawers, the command; four faults fixed, what read clean
module: maintenance_cron_list
---

## Which area was hunted?
- The Scheduled jobs row opened (`ui/settings-maintenance-cron.md`): `includes/fn/maintenance_cron_list.php` and its caller in `includes/settings/maintenance.php`; the save in `maintenance.save.php`, `pg_cron_jobs()`, `pg_cron_interval_label()`, `pg_cron_job_active()`, the search index's delta rule and the job scripts the notes speak of were read beside it. PR #14105.

## What did the hunt's PR fix?
- A job script's path with a space (or a quote) was printed bare in the command: the task split it and ran PHP on a file that does not exist. `pg_maintenance_cron_command()` now single-quotes such a path on unix (a `'` inside becomes `'\''`) and double-quotes it on Windows; a plain path stays bare.
- The Search index drawer said "Run it every 1 hour" above a note that a full read is better once a day: a command-line run always does the full pass, only the general job's hourly runs are deltas. The drawer now says once a day (`pg_maintenance_cron_task_interval()`, `_task_schedule()`), the note "Not more than once a day". The row keeps "Recommended: every 1 hour", the general job's schedule.
- With Run the jobs with the general job off, a job's switch is hidden, but a click on the job's name still toggled it through the label's `for=` (a label click toggles a hidden checkbox in Chromium), and Save stored a change nobody saw. The name is a `<label>` without `for`; the switch keeps `aria-labelledby`, and the settings search still reads the name.
- The Recurring payments note asked for "PayPal Website Payments Pro", a name the payment gateway list does not show; it says "PayPal Payments Pro".

## What read clean?
- The rows: only `dispatch` jobs, catalogue order, a saved name not in the catalogue ignored, a job switched off by `pg_cron_job_active()` with its note and link, an unknown one "Switched off".
- The save filters the posted names against the catalogue; the switch is never disabled, so switching the master off keeps the selection.
- The drawers: one a dispatch job, unique ids, Copy, the dialog's `data-pgdrawer="open"` swap in `fragment.php`, the extension warnings; an inline job's first step and no "leave it to the general job" step.

## What is left?
- `pg_cron_interval_label(3600)` reads "every 1 hour" (`includes/fn/cron.php`, outside the area); wording only, not changed.
