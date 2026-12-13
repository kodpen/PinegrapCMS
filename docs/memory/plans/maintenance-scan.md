---
name: maintenance-scan
description: Plan (owner 2026-12-13): a Site Settings section "Maintenance scan" that runs the System Status checks, the maintenance tools and the Security Scan as one scan and fixes what is ticked; steps MS1-MS7
priority: 6
---

## What is asked?
- Owner (2026-12-13): one scan for the maintenance tools and the Security Scan, in a section of its own, daily, weekly, monthly or by hand, a list of the problems, a fix for the ticked ones, and no trip to another screen for a maintenance job. His words and the four decisions: `workflow/decisions-made-product-228.md`.

## What is there already?
- The System Status checks (`get_system_status_checks()`, cached ten minutes, `platform/system-status-check-rules.md`) and their Fix buttons on the dashboard card.
- The maintenance tools as one list (`includes/fn/maintenance_tools.php`, `ui/settings-maintenance-tools.md`): table scan, server caches, CA bundle, Clean Up (a link to `clean_up.php`), server rules, write permissions.
- The Security Scan (`waf/security-scan-overview.md`): its daily job, the `security_finding` table, Quarantine and Ignore a row at a time, the alert `security_finding`.
- Missing: one run for all three, one list of what is wrong, a fix for several lines, a schedule the person chooses, Clean Up in place.

## Which steps?
Each waits for the one before it. What each changes: `maintenance-scan-steps.md`; the screens in words: `maintenance-scan-screens.md`.

- MS1 (M) One list of what maintenance finds: the pure model, the joined run, its state row. No screen.

- MS2 (M) The section "Maintenance scan" in Site Settings: its head, the Problems row, Scan now; the Tools row and the Security Scan row move in.

- MS3 (M) Tick and fix: the tick boxes, "Fix the selected", its confirm, each line's result.

- MS4 (M) Clean Up in place: its list and its delete inside the section.

- MS5 (S) The schedule and the report: daily, weekly, monthly or by hand; the alert.

- MS6 (M) The other jumps: every maintenance line that leaves the section for one action gets it in place; the dashboard's links lead to the section.

- MS7 (S) Close-out.

## What binds every step?
- The scan only reads. A fix runs only for a line a person ticked and only from the panel; neither the API nor MCP fixes (`waf/security-scan-api.md` stays read only).
- A scheduled run never fixes.
- Who may tick a line is who may press its tool today (`ui/settings-maintenance-tools.md`, `waf/security-scan-section.md`); a line the person may not fix shows with no tick box.
- No visitor request is slowed: a run works inside a time budget and resumes, as the Security Scan does.
- A check row and its fix share one read; a fix that changes a check calls `pg_system_status_forget()`.
- Every screen step copies its parts from the Design examples screen, opens the section on a sandbox at 1440 and 390 px, light and dark, and fills "Screen check".
- Field names, card ids and anchors of the moved rows stay; a link to an old place still opens the row (`pg_settings_legacy_anchors()`).

## What waits for the owner?
- Nothing. No schema: the schedule and the last run are one JSON row of `config_text` (`data/config-table-no-varchar.md`); security findings stay in `security_finding`.

## What is not built?
- A scan that fixes by itself; a fix through the API or MCP; a menu row or a screen outside Site Settings; a new dashboard card (the System Status and Firewall cards link to the section).
- The old dashboard's System Status widget stays as it is drawn.

## Close-out
- MS7, by the architect: `ui/settings-maintenance-scan.md` written from what landed; `waf/security-scan-overview.md`, `waf/security-scan-section.md`, `ui/settings-maintenance-tools.md`, `ui/settings-maintenance.md` and `platform/clean-up-tool-file-list.md` checked against it; this plan's three files deleted.
