---
name: bug-hunt-areas-maintenance-tools
description: Bug hunt of the maintenance tools home (2026-12-01): Site Settings' Tools row, its jobs, confirmations and answers, on a sandbox at 1440 and 390 px; two faults fixed, one left for a fix of its own
module: maintenance_tools
---

## Which area was hunted?
- The Tools row of Site Settings › Updates and maintenance (plan maintenance-tools-home, #12604, #12637): its lines, each job's button, confirmation, answer and failure, the closed line, the card's Tools link and Fix, the old widget reading the same list.
- Read: `includes/fn/maintenance_tools.php`, `includes/panel/system.php` (the five jobs), the jobs' rows in `includes/panel/actions.php`, `pg_health_job()` and the confirm handler in `backend.src.js`, the dialog's pane paint, the push script's paint, `includes/settings/maintenance.php`, the Write Permissions and Web Server Rules checks in `includes/fn/system_status.php`, `pg_server_config_scan()` / `pg_server_config_repair()`.
- Sandbox: the row at 1440 and 390 px, light and dark; Clear, Run and Update pressed and answered; the new dashboard's Tools link.

## What did the hunt's PR fix?
- "Notifications on this device" never showed in the row: the push script reveals `.pg-push-row` when it paints, at page load, before the pane exists. The dialog now asks for a fresh paint when a pane carrying that line arrives.
- Write Permissions offered Fix (0777 / 0666) while grey: a scan that ran out of time with nothing refusing. Fix is now offered only while the check is red or amber, in the row, the widget and the card's chip.

## What was left for a fix of its own?
- After a job the row keeps its old facts (the CA bundle's date and count beside an answer naming the new ones) and a done Fix stays pressable: `pgHealthReload()` redraws only widget 2. Reading the pane again needs an entry point on `pgSettingsModal`, the dialog code the Site Settings search hunt (#12729) was changing; written up in the hunt's PR.

## What read clean?
- Roles: buttons drawn only for the role each endpoint answers; tokens checked; a manager sees Run and Clear, an administrator also Fix and Update.
- Ids never shared between the widget, the row and the card's Fix; `type="button"` and `no-submit`, nothing posts with Save and closing the dialog after a job asks nothing.
- Confirmations ask before Clear, Fix and Update; a "no" stops the job. Answers open under their line, failures read the job's own failed sentence.
- The Tools link opens the dialog over the dashboard at the row; the closed line reads "Nothing to do" or the names in warn or fail.

## What was judged decided, not a fault?
- The table scan asks nothing first; the card is not redrawn after a chip's Fix (`ui/settings-maintenance-tools.md`).
