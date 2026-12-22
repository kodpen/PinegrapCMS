---
name: security-scan-known-php-files
description: Security Scan - PHP files outside the integrity reference that raise no file_php_unknown, generated data files checked by content (#13025); an unpacked update: security-scan-update-stage.md
module: security_scan_files
---

## Which PHP files outside root and includes/ pass?
- `pg_security_php_known_outside_reference()`: the shipped list (`pg_security_php_shipped_outside_reference()`), `data/temp/lang_<code>.php` (language cache), `data/config.tmp<uniqid>.php` (config.php while written), and the generated data files of `pg_security_php_generated_kind()`.
- A new PHP file the release ships outside root and `includes/` must be added to the shipped list; `tests/security_scan_files_test.php` fails until it is.
- Everything but the shipped list is still read for shell marks (`file_shell_mark`).

## What is a generated data file, and how is it checked?
- A file the software writes under `data/` with a `.php` name only so the web server never serves its content. It passes by its exact name and its content: `pg_security_php_generated_content_known()`, the `generated` read of `pg_security_files_read()`, the whole file up to 1 MB.
- An unread file, one over 1 MB or one whose content is not the software's is `file_php_unknown` (high), as any unknown PHP file.
- A new generated `.php` file goes into `pg_security_php_generated_kind()` with its content check, reusing the writer's own reader.

## Which generated data files are there?
- Only `data/campaign_profile_flows_<32 lowercase hex>.php` (`core/campaign-profile-switch-writer.md`): the guard line `<?php exit; ?>` then a state `pg_profile_flow_switch_parse()` accepts. Code after the state, another first line or no valid state is a finding; a near name (other characters, `.php.php`, another folder) is one whatever it holds.
- Before #13025 a fresh install or upgrade to 2026.11.0 reported it high, and quarantining it as advised dropped the conversion's due mark.
- No other `.php` file is written under `data/` outside the upload folders (searched for #13025): the language cache and config.tmp are matched by name only.
