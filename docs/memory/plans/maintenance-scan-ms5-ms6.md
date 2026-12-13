---
name: maintenance-scan-ms5-ms6
description: Plan maintenance-scan, steps MS5 and MS6 in detail: the schedule and the report of a scheduled scan; then every maintenance line that still leaves the section, and the dashboard's links
priority: 6
---

## What does MS5 build?
- The Schedule row (`maintenance-scan-screens-rows.md`) and its save in `maintenance_scan.save.php`: `schedule` in the state row, one of `daily`, `weekly`, `monthly`, `manual`; default `daily`, so a site that updates keeps today's daily scan.
- A job script in the heavy lane that runs the joined run when it is due (a day, seven days, a calendar month since `finished`) and resumes inside its budget (`platform/scheduled-job-resume.md`). `security_scan_job.php` stops scanning by its own clock and follows this one, so the files are not walked twice.
- The job joins the list of Site Settings › Updates and maintenance › Scheduled jobs with its name and last run (`ui/settings-maintenance-cron.md`).

## What does a scheduled run report?
- Owner (2026-12-13): "Yalnız tarasın ve bildirsin". It writes the lines to the state and fixes nothing.
- One operations alert, code `maintenance_scan` (`platform/ops-alerts.md`, the once-a-day rule): sent when the run ends with a line that was not there at the run before; its text names the counts by severity and links to the section. Nothing new, nothing sent.
- The alert `security_finding` tells a new finding once (`workflow/decisions-made-product-231.md`); what it told is not told again by the new one.
- Development mode silences it as it silences the security alerts (`workflow/decisions-made-product-180.md`).

## What must MS5 not skip?
- `manual` stops the scheduled security scan too. The Schedule row's pill is amber, the head adds "No scheduled scan", and the Firewall card's line reads the same state.
- With Operations alerts off the row says "Alerts are off: nobody is told." and offers "Open Operations alerts".
- A run by hand never sends the alert: the person is looking at the list.
- Tests: when a run is due for each choice (pure, with fixed times, the month's last day included); which lines are new against the run before; the alert's text for 0, 1 and several.

## What does MS6 build?
- First a census in the PR body: every System Status check, tool line and brief line whose way out leaves the section, with where it goes today. Read from `includes/fn/system_status.php`, `maintenance_tools.php` and `includes/dashboard/brief.php`.
- Owner (2026-12-13): "bu tarz bakım zıplamalarını bitirelim". A way out that is one action runs in place with its list under the line (missing rules, folders that refuse a write, tables that need repair, visitor records to trim).
- A way out that is a screen of work of its own keeps a link named "Open …": Software Update, Backups, Database Engine. The line still says in place what is wrong and since when.
- A way out that is a setting opens its Site Settings row inside the dialog (`data-pg-set-goto`), never a page load.

## Which links change in MS6?
- The System Status card's head link "Tools" and the Fix at the foot of a chip's panel (`pg_maintenance_tools_fixes()`) lead to the section's row; a Fix that runs in the card today keeps running there.
- The greeting's deep database check line names the section.
- The old dashboard's System Status widget is not redrawn (`ui/dashboard-system-status-gauge.md`); its links arrive through the legacy anchors.
- `ui/notification-links.md` holds: a link is offered only to a person who may use what it opens.

## What must MS6 not skip?
- The census lists every line, also the ones left as they are, each with the reason. A line missing from it is a line nobody looked at.
- Screen check at 1440 and 390 px, light and dark, for each line changed, and the card's links on the new dashboard.

## Done when?
- From the section, no maintenance job that is one action opens another screen, and the PR's census shows it.
