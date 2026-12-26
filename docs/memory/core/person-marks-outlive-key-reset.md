---
name: person-marks-outlive-key-reset
description: A person's marketing answer and erasure outlive a reset of the encryption key: the kept keys (config_text person_mark_keys), the one reader pg_person_marks(), who must use it
module: person_marks
---

## What holds after Reset Encryption Key?
- A person's marketing answer and erasure outlive a reset of the encryption key. The marks of a person (`pg_privacy_person_token()`, `pg_privacy_number_token()`) are made with the key and cannot be made again, so the reset keeps the key it replaces and a person is looked for by the mark of every key.
- Architect (2026-12-26): a kept key serves the marks made with it and nothing else. It opens no stored value and is never shown, logged, exported or handed to the API.

## Where are the keys kept?
- `config_text` row `person_mark_keys`: a JSON list of `pgenc2:` texts, each an earlier key sealed with the site's own. Only `includes/fn/person_marks.php` names the row or opens it (`tests/person_marks_test.php` fails otherwise).
- An entry that does not open is passed over and stops no check. The same key is kept once; the site's own is never among them.

## Which reader does a new lookup use?
- `pg_person_marks($emails)`, `pg_person_marks_sql($emails)` for `consent_log`, `pg_person_marks_of()` (mark => address), and `pg_person_number_marks()` / `_of()` for phone numbers. The marks of the site's own key come first.
- What is written carries the mark of the present key alone (`pg_privacy_person_token()`). Reading `consent_log`, the audit trail's `marks` or an erased address with that function alone misses what stands under an earlier key.
- The rows of all keys are one history: the last answer decides, a refusal under an earlier key stands against a yes in a file, and an erasure reaches the rows of every key. An erasure's audit line names only present marks (`kept_tokens` of the scope is left out of `others`).
- Rows are never written again to join them. No screen counts people by their mark.

## In which order does the reset write them?
- `pg_encryption_key_reset_write()`: `keep` first, outside the transaction. The row then holds the entries it had and, sealed with the new key, the old key and each key it opened: whichever key `config.php` holds after a cut opens all it needs. `kept` takes the old seals out once the file is written; a refused write takes the new ones out.
- When the row cannot be written the key stays as it is, and the screen says so.

## What does the log's retention do with two keys?
- `pg_privacy_retention_run()` compares "same person" in SQL by the mark as it is stored, so an answer under an earlier key counts as another person's last one and is kept longer, never removed too early.

## How was it tried?
- MySQL 8.0.46 and MariaDB 11.8 (2026-12-26): refusal and erasure, up to four resets, one cut before and one after `config.php`; then an import run to its end: refused and erased stayed out by address and by number, a new person came in. A later erasure cleaned the rows of every key.

Related: docs/memory/core/consent-log-and-audit-trail.md, docs/memory/platform/encryption-key-reset-links.md, docs/memory/core/sealed-values-places.md
