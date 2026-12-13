---
name: maintenance-scan-ms2
description: Plan maintenance-scan, step MS2 in detail: the Site Settings category Maintenance scan, its head and Scan now, the Problems row read only, the Tools and Security Scan cards moved in
priority: 6
---

## What is built?
- The category `maintenance_scan` after `maintenance`, heading "Running the site" (`ui/settings-modal-architecture.md`, "How do you add a category?"): the `registry.php` entry with sections and Turkish search words (bakım taraması, tarama, sorun, karantina, temizlik), `includes/settings/maintenance_scan.php`, `maintenance_scan.save.php`, the root wrapper `settings_maintenance_scan.php`, the help row.
- The pane by `maintenance-scan-screens.md`: purpose line, head, the rows Problems, Tools, "Quarantine and ignored". The Schedule row is MS5's; the tick boxes are MS3's.

## What moves?
- The Tools card: out of `includes/settings/maintenance.php` and `pg_maintenance_fold_order()`, drawn here by `pg_maintenance_tools_row_html()` with its ids (`pgset_tool_<action>`, `_state`, `_result`, `_message`) and its `[data-pg-tool]` handler untouched. The dialog still calls `pg_push_refresh()` when this pane arrives.
- The Security Scan card: out of `includes/settings/firewall.php` and `pg_firewall_fold_order()`. Its open findings are drawn in the Problems row; its quarantined and ignored ones in "Quarantine and ignored", with Restore and Reopen (`pg_security_section_actions()`). The ids `pg_scan_list` and `pg_scan_list_rows` and the row actions' handler stay.
- One "Scan now": the card's own button and run line are not drawn here; the head's button runs the joined scan. The Firewall card on the dashboard keeps its own "Scan now".
- At each old place one line and the quiet button "Open Maintenance scan" (`data-pg-set-goto`).
- `pg_settings_legacy_anchors()`: `#pgset-tools` and `#pgset-scan` open the new pane's rows, so the dashboard's links, the brief's link and stored links still arrive.

## How does Scan now work?
- An `api.php` action `maintenance_scan_step` (Manager and above, token) calls the run of MS1 with 8 seconds a request; the client asks again until done, every 3 seconds while busy, as `security_scan_step` does, and then draws the head and the rows again from the answer.
- The head's line follows the phase ("Scanning now: files, 2,140 so far"); a failed request shows the sentence of `data-pg-scan-failed`.
- A run finished here calls `pg_cron_ran()` for the job of MS5 when it exists.

## What must not be skipped?
- The Problems row follows `maintenance-scan-problem-rule.md`: on a sandbox with nothing wrong it reads "Nothing to do" and lists nothing. A picture of that state is in "Screen check".
- A `none` line shows where it is settled: a Site Settings row opens in the dialog (`data-pg-set-goto`), a screen as "Open …".
- A grouped line opens to its single findings, each with its own Quarantine or Ignore as today.
- The development mode line of the scan (`pg_security_development_line()`) and the "not judged" line (`pg_security_files_unjudged_text()`) stay, under the head.
- `tests/settings_deep_links_test.php`, `settings_maintenance_fold_test.php`, `maintenance_tools_test.php` and `security_scan_section_test.php` are updated, not deleted; `waf/security-scan-section.md`, `ui/settings-maintenance-tools.md` and `ui/settings-maintenance.md` are corrected in this PR.
- What the step meets on the moved cards and is not yet in the look (`card-header`, `form-text`) is brought to the look here (`workflow/screen-step-fixes-what-it-meets.md`).

## Screen check?
- A sandbox at 1440 and 390 px, light and dark: nothing wrong; a planted unknown PHP file and a missing server rule; seven application keys (one grouped line); a scan running; the two old places; a link to `#pgset-tools` and one to `#pgset-scan`.

## Done when?
- Every state above is in the PR's "Screen check", the four tests pass, `check_look.php` and `check_bs6.php --strict` pass.
