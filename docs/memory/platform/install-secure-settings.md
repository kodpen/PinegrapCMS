---
name: install-secure-settings
description: What a new installation starts with: Require Strong Password on, Password Hint off, the firewall in Monitor mode with Block unknown bots; the administrator's password rule; running sites keep theirs
module: install_first_day
---

## Which secure settings does a new installation start with?
- Require Strong Password on (`config.strong_password` 1), Password Hint off (`password_hint` 0), Enable Firewall on (`waf_enabled` 1) in Monitor mode (`waf_mode` `monitor`), Block unknown bots on (`block_unknown_bots` 1).
- Monitor mode records and refuses nobody; the site owner switches to Block mode on Site Settings › Firewall and HTTPS. The bot filter records only while its own switch is on, so it is on too.
- Every new installation gets them, whatever its starter's dump carries: `includes/install/baseline.sql` holds the values, the classic starter's dump (`data/backups/english_default/sql.sql`) the two password ones, and the owed step `secure_settings` writes `pg_install_secure_settings()` (`includes/fn/install_owed.php`) once the versions are done.
- System Status then shows Password Hint and Strong Password green, Web Application Firewall and Unknown Bot Filtering amber.

## What is not touched?
- A running site: no upgrade step writes these settings. The column defaults stay as they were.
- A restored backup: it keeps the backup's own values; the owed step is a new site's only.

## Which password does the Administrator step ask for?
- A strong one, for a new site and for a restored backup alike, in the browser, on the server and in the command-line installation (`PG_INSTALL_ADMIN_PASSWORD`): `pg_install_admin_password_refusal()`, which asks `pg_password_refusal()` with the strong rule and its message. The rule's list stands under the field.

## Who else feels the switch?
- `strong_password` is one switch for the whole site: visitors who sign up on a new site are asked for a strong password too. The checkout has no password field of its own; it links to the sign-up page.

## Why did Continue need two presses after a refused password?
- Leaving the field took its error line away while the button was pressed; the button moved up and the browser sent no click. `pg_install.js` now checks a field left by a press after the mouse button is up (`tests/install_field_leave_test.php`).

Tests: `tests/install_secure_settings_test.php`. A tool or test that installs a sandbox needs a strong password.
