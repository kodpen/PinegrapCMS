---
name: settings-maintenance-cron
description: Site Settings › Updates and maintenance, the Scheduled jobs row opened: the general job's command line, one row a job with its switch, a numbered steps drawer a job
module: maintenance_cron_list
---

## How is the Scheduled jobs row drawn open?
- Card `pgset-cron`: the group General job with its command on one read-only line (`<code>` + Copy, `pg_copy_button()`), "Recommended: every minute", how often it really runs (`platform/general-job-interval.md`), the OS family; the switch "Run the jobs with the general job" (`job_dispatch_enabled`); the group Jobs with one row a job.
- The master and each job's switch are `pg-switch` (the master through `pg_maintenance_settings_switch()`), no `div.switch` since #12454.
- The name is a `<label>` without `for`: the switch takes it through `aria-labelledby`, as a `for=` label toggled the hidden switch while the master was off (#14105).
- A row: name (a `<label>`, so the settings search finds the card by a job's name: #12036; a job its own switch turned off has a note beside it in `pg-text-meta`, on the same line), one line of what it does, "Recommended: once a day" (an inline job: "With every run of the general job"), the ghost button "How to schedule it" and the job's switch `job_dispatch_job[<name>]`, hidden with `d-none` while the master is off, never disabled, so the selection stays posted.
- A row's id is `pgsub-cron-<name with hyphens>` (`pg_maintenance_cron_row_id()`), so `pg_settings_link('maintenance', <id>)` lands on that very job (a `pgset-` id there would end the card for the settings search); Search and audits leads there (#21680).
- The rows are every `pg_cron_jobs()` entry with `dispatch` true, in the catalogue's order; a job switched off by a Site Settings switch that writes config.php links that switch: E-mail Campaigns says "Off under E-mail › Campaign mail" (`pg_maintenance_cron_off_note()`); it said "disabled in config.php" before, sending the operator to the file.

## Where is it built?
- `includes/fn/maintenance_cron_list.php`: `pg_maintenance_cron_command()` (Windows php.exe form, every other family the unix form; a path with a space or quote is quoted, #14105), `pg_maintenance_cron_job_line()`, `pg_maintenance_cron_rows()`, `pg_maintenance_cron_steps()` / `_notes()`, `pg_maintenance_cron_list_html()`, `pg_maintenance_cron_guide_drawer()`. Test: `tests/settings_maintenance_cron_test.php`, which fails when a new dispatchable job has no line.
- A new job in `pg_cron_jobs()` needs a case in `pg_maintenance_cron_job_line()`, one sentence of at most 110 characters.

## What does a job's drawer hold?
- Id `pgset-cron-<name with hyphens>-guide`, printed through `$pg_settings_modals`, the stepper of the assistants' guides (`ui/settings-assistants-help-lines.md`): an inline job first "Usually not needed"; then open the scheduled tasks (Task Scheduler on Windows, the hosting panel's cron or `crontab -e`), add this command with Copy, its schedule, the job's notes as short steps, "Or leave it to the general job".
- The schedule step and the drawer's line give a task of the job's own: the same as the row but for Search index, once a day, as a command-line run always reads the whole site while the general job's hourly runs only add what changed (`pg_maintenance_cron_task_interval()`, #14105).
- A missing PHP extension (pdo_mysql for Auto backup, DOM for HTML structure) is a warning at the drawer's top.

## What went with it?
- The drawer `cron_jobs` "Setup Instructions" (eleven jobs, a paragraph each, a code editor a command) and the `$cron_job_*`, `$output_job_dispatch_switches` and `$output_warnings_for_*` variables of `includes/settings/prep.php`. The save (`maintenance.save.php`) and the field names are unchanged.

Related: docs/memory/ui/settings-maintenance.md, docs/memory/platform/scheduled-job-resume.md
