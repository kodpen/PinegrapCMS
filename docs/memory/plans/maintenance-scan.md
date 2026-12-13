---
name: maintenance-scan
description: Plan (owner 2026-12-13): a Site Settings section "Maintenance scan" that runs the System Status checks, the maintenance tools and the Security Scan as one scan and fixes what is ticked; steps MS1-MS7
priority: 6
---

## What is asked?
- Owner (2026-12-13): one scan for the maintenance tools and the Security Scan, in a section of its own, daily, weekly, monthly or by hand, a list of the problems, a fix for the ticked ones, no trip to another screen for a maintenance job, and no "problem" where nothing is wrong. His words and the decisions: `workflow/decisions-made-product-228.md`, `decisions-made-product-229.md`.

## What is there already?
- The System Status checks (`get_system_status_checks()`, `platform/system-status-check-rules.md`), the maintenance tools as one list (`ui/settings-maintenance-tools.md`), the Security Scan with its daily job and its findings (`waf/security-scan-overview.md`), Clean Up on a screen of its own (`platform/clean-up-tool-file-list.md`).
- Missing: one run for all, one list of what is wrong, a fix for several lines, a schedule the person chooses, Clean Up in place.

## Why a file for each step?
- Owner (2026-12-13): "plan detaylı olsun yoksa işçiler atlar". Each step's file ends with "What must not be skipped?" and "Done when?"; a worker reads its step's file, the rule and the screen files before it starts, and its PR body answers every line of "What must not be skipped?".

## Which steps?
Each waits for the one before it.

- MS1 (M) One list of what maintenance finds: the model, the joined run, its state row. No screen. `maintenance-scan-ms1.md`

- MS2 (M) The section in Site Settings: head, Scan now, the Problems row read only; the Tools and Security Scan cards move in. `maintenance-scan-ms2.md`

- MS3 (M) Tick and fix: the tick boxes, "Fix the selected", its confirm, each line's result. `maintenance-scan-ms3.md`

- MS4 (M) Clean Up in place: its list and its delete inside the section. `maintenance-scan-ms4.md`

- MS5 (S) The schedule and the report of a scheduled scan. `maintenance-scan-ms5-ms6.md`

- MS6 (M) The other jumps and the dashboard's links. `maintenance-scan-ms5-ms6.md`

- MS7 (S) Close-out, by the architect.

## What binds every step?
- `maintenance-scan-problem-rule.md`: what a problem line is, its fix kind, what never happens.
- The screen: `maintenance-scan-screens.md` and `maintenance-scan-screens-rows.md`, built from existing parts only.
- The scan only reads. A fix runs only for a line a person ticked, from the panel; a scheduled run, the API and MCP fix nothing (`waf/security-scan-api.md` stays read only).
- No visitor request is slowed: a run works inside a time budget and resumes.
- Field names, card ids and anchors of the moved cards stay; a link to an old place still arrives.
- Every screen step opens the section on a sandbox at 1440 and 390 px, light and dark, and fills "Screen check".

## What waits for the owner?
- Nothing. Owner (2026-12-13), of the pictures of the screen (agent channel messages 2155 and 2156): "Onaylıyorum".
- No schema: the schedule and the last run are one JSON row of `config_text` (`data/config-table-no-varchar.md`); findings stay in `security_finding`.

## What is not built?
- A scan that fixes by itself; a fix through the API or MCP; a menu row or a screen outside Site Settings; a new dashboard card. The old dashboard's System Status widget stays as it is drawn.

## Close-out
- MS7: `ui/settings-maintenance-scan.md` checked against what landed; `waf/security-scan-overview.md`, `waf/security-scan-section.md`, `ui/settings-maintenance-tools.md`, `ui/settings-maintenance.md` and `platform/clean-up-tool-file-list.md` agree with it; the changelog's `[NEW]` line named in the PR body; this plan's files deleted.
