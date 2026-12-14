---
name: security-scan-section
description: Security Scan findings in Site Settings › Maintenance scan: the run and its state row, the findings list, Quarantine and Restore (data/quarantine), Ignore with a note, Scan now
module: security_scan_section
---

## Where is it?
- `includes/fn/security_scan_section.php` (pure above "Disk and database"); the actions `includes/panel/security.php`; the client at the end of `backend.src.js`. Tests `tests/security_scan_section_test.php`.
- Since #15403 drawn by Site Settings › Maintenance scan (`ui/settings-maintenance-scan-pane.md`): open findings as Problems lines (`pgset-scan`), quarantined and ignored ones in "Quarantine and ignored" (`pgset-scan-kept`, the list keeps `pg_scan_list` / `pg_scan_list_rows`). Firewall and HTTPS keeps a row saying it moved, with "Open Maintenance scan".

## How does one run go?
- `pg_security_scan_run($budget)`: files (`pg_security_files_run()`), then stored content (`pg_security_content_pass()` with the cursor kept in the state), then accounts and settings (`pg_security_accounts_scan()`, unseen ones closed to gone). One run at a time by `GET_LOCK('pg_security_scan')`; a second caller answers busy.
- State: `config_text` row `security_scan` (`pg_security_scan_state()`); the file scan's row `security_scan_files`, the accounts step's `security_scan_staff_roles` (`security-scan-accounts-settings.md`).
- Called inside the maintenance scan's run (`maintenance_scan_job.php` on the scan's schedule, `ui/settings-maintenance-scan-schedule.md`, and its Scan now `maintenance_scan_step`) and by the dashboard card's Scan now (`api.php` `security_scan_step`): 8 s a request, asked again until done, every 3 s while busy. It has no scheduled job of its own.

## What does the list show?
- `pg_security_section_rows()`: open worst and newest first, then quarantined, then ignored (dimmed); gone ones left out; at most 300. A row (`pg_security_section_row()`): severity tile and pill, the reason as title, the place, the detail (a content finding's hosts and fields; a server settings file's new or changed), "What to do", when it was found, and the actions.
- Reason and advice: `pg_security_rule_text($kind, $detail)` joins `pg_security_file_reason()` / `pg_security_file_advice()`, `pg_security_content_rule_text()` and `pg_security_accounts_reason()` / `_advice()`; the test fails for a kind with no text.

## Which actions does a row offer?
- `pg_security_section_actions()`, drawn by `pg_security_section_buttons()` (the row's and a Problems line's): open → Turn it off (`pg_security_switchable()`: `system_info_public` only), Quarantine (file kinds only) and Ignore; quarantined → Restore; ignored → Reopen.
- Turn it off: switch off, finding gone (`platform/system-info-page.md`). `api.php` `security_scan_act` (Manager and above, token) answers with the Maintenance scan's head and rows.
- Quarantine only for `file_php_unknown`, `file_upload_executable`, `file_picture_php`, `file_shell_mark` (`pg_security_quarantinable()`); never `file_server_config`, as moving the root `.htaccess` could take the site down. It asks first (the only danger dialog).
- Quarantine moves the file to `data/quarantine/<sha1(place)>.quarantine` (run by nothing; the folder has `Require all denied`, the walk skips it) and marks every open quarantinable finding of that place quarantined. A copy already there from an earlier Quarantine of the place is kept as `<sha1>.<n>.quarantine`. Restore moves it back only when nothing is at the place again, and the place's quarantined findings become open.
- Both refuse when a folder of the place is no longer the one the walk found (`pg_security_place_folder_real()`: a segment turned into a symbolic link), so neither moves a file outside the site's folders.
- Ignore first shows a note field ("Why is it ignored?", 255 characters, `pg_security_note_clean()`); Return in it sends the note, not the settings form. Each action writes a Site Log line.

Related: `security-scan-api.md`, `security-scan-findings.md`, `security-scan-file-scan.md`, `security-scan-overview.md`.
