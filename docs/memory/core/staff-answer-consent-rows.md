---
name: staff-answer-consent-rows
description: A marketing refusal belongs to the address and is kept in the consent log, whoever wrote it down: rows of staff (panel), an application (api) and an erasure, which writers, what stays silent
module: consent_staff, consent_trail
---

## Where is a marketing refusal kept?
- In `consent_log`, whoever wrote it down (architect, 2026-12-25, #20450). Its newest line of a person, channel and purpose is never cleared (`privacy-log-retention.md`); the audit trail's lines are.

## What does staff's or an application's answer write?
- `pg_consent_log_staff()` / `pg_consent_log_staff_many()` (`includes/fn/consent_staff.php`): one `email`/`marketing` row an address, source `panel` or `api` as `pg_audit_actor()` names who acts, with the token and the contact's id, no IP or browser. A job and a visitor write none here.
- Only when the answer changes (`pg_consent_staff_due()`): it differs from the address's last row, or from the contact's own last one (it had another address). A no is also new over a file's no, and after an unanswered confirmation mail.
- After the save; for a new contact after `customer.created`. None for a contact without an address or one nobody asked (`opt_in_unasked`).
- It lifts no bounce block, unlike `pg_consent_log_answers()` with source `panel`: the contact screen's "Allow again" does.

## Which writers call it?
- `pg_contact_form_sync_opt_in()` (Create Contact where an answer was chosen, Edit Contact with the switch moved, the list's quick edit, a Workspace change), `pg_contact_bulk_set_opt_in()` (Opt-In/Opt-Out Selected, in groups of 200), `POST /customers` and its update, `pg_email_keep_opt_out()` when staff give a contact an address that refused.
- Import Contacts, Import Users and the shop import: a file's no for a contact on file, source `panel`, without an event (`pg_contact_import_refuse_address()`).
- Undo of a Workspace change: `workspace-contact-opt-in-undo.md`.
- Not: contact group lists (`opt_in` table), merges, İYS and MailChimp.

## What does an erasure write?
- `pg_consent_log_erasure()`, last in `pg_privacy_erase()`, once the engine is through the log: `refused`, source `erasure`, the token alone. Each address: `email` and `sms`; each phone number: `sms`, by the mark `pg_privacy_number_token()`.
- None for an address or number another contact, account or record keeps (`marks`, `_pg_privacy_erase_shared_emails()`, `pg_privacy_number_holders()`), no second one while the last row is an erasure's, none by a retention rule, no webhook.
- An erasure by hand on `privacy_erase.php` counts as asked for: the two cannot be told apart.

## And what was there before?
- Step `upgrade_2026_11_0_consent_from_trail()` copies the trail's answers and erasures once with their own time (`includes/fn/consent_trail.php`), 5,000 lines at a time; `config_text.consent_from_trail` holds the place, then `done`. 300,000 lines took 2 s. Its readers stay as they are. The trail names no erased number, so an earlier erasure has rows for addresses alone.
- So a row may be newer by id and older by time: whoever reads the answer in force orders by time, then id (`pg_consent_log_current()`; audiences and `GET /customers/{id}/consents` did by id before).

Tests: `tests/consent_staff_test.php`, `tests/import_refusal_test.php` (SQLite).

Related: docs/memory/core/refusal-outlives-contact.md, docs/memory/core/consent-log-writers.md, docs/memory/core/personal-data-erasure.md, docs/memory/api/api-customer-consents.md
