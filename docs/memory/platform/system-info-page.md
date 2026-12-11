---
name: system-info-page
description: The System Info page si.php behind the switch "Public System Info page" (off: Administrators only), PHP's information in si.php?part=php, pi.php removed, the error page's pass/fail lines
module: system_info
---

## What decides who opens si.php?
- Owner (2026-12-11): the switch "Public System Info page" in Site Settings › Firewall and HTTPS, HTTPS card, last row; off by default. Off: only a signed-in Administrator (role 0); nobody signed in goes to sign-in, another role gets 403. On: everybody, as before. Why: the page tells any visitor the server's versions, folders and PHP settings.
- Stored as `config_text` row `system_info_public` ('1' on, no row off), no schema change. `pg_system_info_public()` answers off when the row cannot be read (no database, no table).
- Pure gate `pg_system_info_open($public, $role)`; module `includes/fn/system_info.php`, tests `tests/system_info_test.php`.
- Running sites: after the update the page is closed to all but Administrators, the owner's chosen default.

## Where is PHP's own information?
- `si.php?part=php` prints `phpinfo()` behind the same gate; the page's PHP card frames it. When the host disabled `phpinfo` the card says so.
- `pi.php` left the package: on the Clean Up list (`pg_clean_up_file_list()`), and step 11.0.321 (`upgrade_2026_11_0_pi_php_removed()`) deletes it, since the update itself deletes no file (`waf/security-scan-retired-files.md`).
- Both answers send `Cache-Control: no-store` and `X-Robots-Tag: noindex, nofollow`.

## What do other screens show?
- System tools lists System Informations for an Administrator, or for everyone with the switch on (`pg_settings_tool_groups()`).
- The HTTPS row's line adds "System Info page public" and opens the row while on (`pg_firewall_fold_https()`).
- Security Scan: `system_info_public` critical finding, its row's "Turn it off" (`waf/security-scan-accounts-settings.md`, `waf/security-scan-section.md`): the switch off, the finding gone, a Site Log line; the answer's `unchecked` names the form's switch, which the client unticks, or Save would turn it on again. The daily scan finds it; turning the switch on raises no finding before the next scan.

## What replaced the error page's "PHP Check" link?
- `router_output_error()` (database cannot be reached) lists pass/fail lines from `pg_system_info_error_checks()`: PHP version supported (7.1+), MySQL support, configuration file read, database server reached, and software tables found once connected. No version or path is printed: the page is shown to anybody.
