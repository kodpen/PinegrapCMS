---
name: maintenance-scan-steps
description: Steps MS1 to MS6 of the plan maintenance-scan: the model of one problem line, the joined run, the section, tick and fix, Clean Up in place, the schedule and its alert, the other jumps
priority: 6
---

## What does MS1 change?
- A module `includes/fn/maintenance_scan.php`, pure above its "Disk and database" line.
- One problem line: id, source (check, tool, security), severity, title, place, what its fix does in one sentence, fix kind (`safe`, `asks`, `none`), the role that may fix it. Built from the failed and warning System Status checks, the tools' lines that ask for attention and the open security findings; a problem two sources report is one line.
- `safe`: caches, server rules, write permissions, CA bundle, table repair, retired release files. `asks`: quarantine, and anything that changes a key, an account or a setting. `none`: a line a person settles elsewhere. A test pins every fix's kind.
- The joined run: drops the status cache, reads the checks and the tools' facts, then runs `pg_security_scan_run()` inside the budget; one run at a time. State in the `config_text` row `maintenance_scan`: started, phase, finished, the counts, the lines of the last run that are not security findings.

## What does MS2 change? (screen)
- A category after `maintenance` in the registry, group "Running the site": its `registry.php` entry, pane file, save file, `settings_<key>.php` wrapper and help row (`ui/settings-modal-architecture.md`).
- The Tools card leaves `includes/settings/maintenance.php` and the Security Scan card leaves `firewall.php`, with their ids, handlers and search words; each old pane keeps one line with a link.
- Scan now asks the run step by step until it is done, as the Security Scan's does today, and draws the head and the Problems row again.

## What does MS3 change? (screen)
- The tick boxes, "Fix the selected" and one panel action that takes the ticked ids and runs each line's own fix in order, answering a result a line. It calls the functions the single buttons call, never a copy.
- A fix kind `asks` runs only when its id was ticked in this request; the action refuses an id the person's role may not fix. Each fix writes its Site Log line.
- A tick on a quarantine line opens the confirm before the run; `file_server_config` is never offered (`waf/security-scan-section.md`).

## What does MS4 change? (screen)
- The Clean Up line opens in place: the Items to Delete list (`pg_clean_up_list_row()`), the Summary (`pg_clean_up_summary()`), the delete through a panel action that uses `pg_clean_up_delete_path()` and `pg_clean_up_count_text()`.
- `clean_up.php` stays a file at the root that sends the person to the section's row, so old links still work. The list and its test are untouched.
- What Clean Up lists beyond the retired release files and `data/temp` comes unticked in the Problems row.

## What does MS5 change? (screen)
- The schedule in the state row: daily (the default, as the Security Scan's job runs today), weekly, monthly, by hand only. A job in the heavy lane runs the joined run when it is due; `security_scan_job.php` follows the same schedule.
- When a scheduled run ends with open problems it sends one operations alert (`platform/ops-alerts.md`, the once-a-day rule) that names the counts and links to the section; `security_finding` keeps its own alert. It fixes nothing.
- "By hand only" stops the scheduled security scan too: the head says so in amber, and the Firewall card's line follows.

## What does MS6 change? (screen)
- First a census in the PR body: every check and tool line whose way out leaves the section, and where it goes.
- A way out that is one action is done in place, its list shown under the line. A way out that is a screen of work of its own (Software Update, Backups, Database Engine) keeps a link named "Open …"; the line says in place what is wrong.
- The System Status card's "Tools" link and the chips' links to a tool lead to the section; the Firewall card's "Scan now" stays.
