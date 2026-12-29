---
name: restore-site-key
description: A backup restored on another server can be given the encryption key of the site it was taken from: the installer's field, the check row site_key_check, the refusal, the result screen
module: site_key_check
---

## Where is the key of the old site given?
- The installation screen, first step, "Encryption key of the site the backup was taken from" under "Backups on this server": drawn only where the server has no key of its own (`pg_encryption_key_own()` is empty), shown once a backup is chosen (`pg_site_key_field_html()`).
- A server that has a key keeps it; the field is not there and a posted one is not read (`pg_site_key_posted()`).
- `install/index.php` takes it out of `$_POST` and `$_REQUEST` at the top. It is in no session, log, audit line, error text or result; after a refusal it is typed again.
- The key given becomes the `ENCRYPTION_KEY` of `data/config.php`, so no list of kept keys is needed for it.

## How is it checked?
- `config_text` `site_key_check`: `v1:<rounds>:<salt>:<value>`, PBKDF2-SHA256 with its own label and salt, 300,000 rounds, so it is no token of the site and a short key cannot be guessed from it cheaply.
- Written or renewed right before every dump (`pg_site_key_check_renew()`): `pg_backup_dump_database()` (Backup Manager, the upgrade screen) and the `config_text` unit of `pg_update_backup_dump_unit()` (nightly copy, the update's own copy). No migration step.
- A backup without the row: one sealed value of it is opened instead. With none, the key is used and the step list says "The encryption key could not be checked".
- The check runs on the loaded tables before they change places. A wrong key stops there, the site is as it was, the screen opens at the field and the next try goes on from the loaded backup.

## What if data/config.php defines an empty key?
- The constant cannot be defined twice in a request, so a restore that is given a key there finishes in the next request.

## What is said without the key?
- What is lost for good is counted, and what the site can make again is made: `restore-without-key-mends.md`.
- People with an authenticator app: counted on the result; the code screen says that the app cannot be checked here and that a recovery code can (`pg_mfa_code_refused_text()`).
- The result screen: stored passwords and keys are entered again; refusals and erasures of people no longer in the contacts are not recognised, so the list is checked before an import or a campaign; with the key at hand the backup is restored once more.
- Backup Manager says in one sentence to keep the key apart, where it is, and what a backup without it does not bring back. No button shows the key.

## Is a reset of the key recorded?
- Yes: "The encryption key was reset" in the Site Log and `rotate` in the audit trail (who, when; no key, no figure). The Site Log's Clear removes the first like its other lines; the audit trail's stays.
- A backup taken before a reset needs the key of its own day.

## Tried
- MySQL 8.0.46 (2026-12-26), 495 tables: right, wrong, missing key, row missing, nothing sealed, empty key defined, own key on the server. Right, wrong and missing key on MariaDB 11.8.10 and MySQL 8.4 too. All four dumps carry the row, none the key. Tests: `tests/site_key_check_test.php`.
