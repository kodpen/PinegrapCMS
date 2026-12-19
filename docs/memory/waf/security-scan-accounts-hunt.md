---
name: security-scan-accounts-hunt
description: Security Scan account and settings rules bug hunt (2026-12-19) - what was fixed, what read clean, what is left
module: security_scan_accounts
---

## What was read?
- `includes/fn/security_scan_accounts.php` and `tests/security_scan_accounts_test.php`; the merge and close in `security_scan.php` and `security_scan_section.php`; `pg_php2shell_status()`.

## What was fixed (#16991)?
- An Administrator or Designer made between two scans was stored in the role map with since = the scan that first saw it. On the scan after the 30-day creation window it was still inside the raise window, so it came back as "An account became an Administrator" with another detail, and a finding the operator had ignored opened again. The map now keeps the run time; an account made since the last run gets since = its creation.
- `display_errors = stdout` (or a number like 3) shows errors on the page but was no finding; a boolean ini value `2` was read as off. Now read as PHP's own parser reads them.
- The scheduled task runs `php job.php` on the command line, whose PHP is often another version with another php.ini: the PHP settings and PHP2Shell rules judged that PHP, not the one serving the site, and a web Scan now and the next scheduled run flipped the findings. The command line now judges the copy the last web run kept.

## What read clean?
- First run after install: the installer writes no `user_created` and the first map stores since 0, so no account is new. Role order (Designer 1 above Manager 2): Designer to Administrator reopens, Administrator to Designer keeps since. Lowered then raised again, deleted accounts (dropped from the map, finding gone by the close). Raises by the API, an import or Users: the map reads the table, so every path is seen.
- Fingerprints are kind and place only, so a finding resolves; one query for accounts and one for keys; a revoked or disabled key is no sighting; `api_key_new` agrees with the Maintenance scan's info line (`pg_security_new_key_count()` uses the same rule).
- Folder modes: `fileperms()` follows a symbolic link to the folder the code runs from, which is the one that matters; skipped on Windows. `pg_php2shell_status()`: `8.10` compares above `8.6`, a distribution suffix is read by `version_compare()`.

## What is left?
- The kept web PHP copy is refreshed only by a web run; a host's PHP update is seen at the next Scan now.
- An Administrator lowered to Designer inside the window is reported as a raised Designer (the map rule keeps since); a disabled new account stays reported until Ignore or the window ends.
