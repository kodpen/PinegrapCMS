---
name: restore-keeps-site-state
description: A restore keeps the backup's e-mail addresses and row times and the site's encryption key; a new site's run state is written only for a starter folder or the baseline
module: install_first_day
---

## What does a restore keep that a new site gets written?
- The site's sender and recipient addresses (config, `custom_form_pages`, `page` comments, `products.email_bcc`, `email_campaign_profiles`): a new site's become the settings address, a backup's stay.
- Every row's created, modified and submitted time (`forms.submitted_timestamp` among them): a new site's become the installation's, a backup's stay.
- Both blocks of `install/index.php` ask `pg_install_writes_new_site_state($install_new_site_language)` (`includes/fn/install_first_day.php`): true for a starter folder or the baseline, false for a backup (language '').
- `url_scheme` stays the backup's, except on a new server (another address, or no key of its own) opened over http: `http://`, and the result says Secure Mode is off (`pg_install_restore_plain()`). Before, the panel led to an https address nobody answered.
- "Over http" is the enable guard's own answer (`check_if_request_is_secure()`) with the backup's Trusted Proxies, so turning it on again meets the same words and offer (`waf/waf-secure-mode-enable-guard.md`). It writes a Site Log line, and General settings shows it until "Got it" or Secure Mode is on (`config_text` `secure_mode_off_by_restore`).
- Still written for a backup too: `config.software_language`, `url_scheme`/`hostname`/`path`, `config.last_modified_user_id`, the administrator (`install-run-screen.md`).

## What of the other settings in data/config.php?
- A restore on a server that has a config.php keeps every line of it the installer does not write itself: the mail servers, the campaign job, a time limit, the shop's own constants (`pg_install_config_content()`, #23086). Before, the file was written new and the site went on without its mail server.
- The result then says the site goes on sending with the mail server it had. A new site still gets a fresh file.

## Which encryption key does a restore write into data/config.php?
- `pg_install_encryption_key()`: a restore keeps the `ENCRYPTION_KEY` the existing `data/config.php` defines; a new site, or a server with no key, gets the key typed for the backup, else `generate_encryption_key()`.
- A backup does not carry config.php; on another server its key can be given: `restore-site-key.md`.

## What does a restore without the backup's key lose?
- The sealed values (`core/sealed-values-census.md`): they are entered again.
- The marketing refusals and erasures of people who are no longer in the contacts: their marks are made with the key (`core/person-marks-outlive-key-reset.md`). The result screen says both.

## Why?
- Bug hunt of backup and restore (2026-12-18). Before it a restored backup had every notification address replaced by the administrator's, every submitted form dated the restore's day, and a new key that left the backup destination's secrets, mail and payment keys unreadable on the site it was taken from.
- Tests: `test_install_writes_new_site_state`, `test_install_restore_keeps_site_addresses`, `test_install_restore_keeps_row_times`, `test_install_encryption_key` in `tests/install_first_day_test.php`.
