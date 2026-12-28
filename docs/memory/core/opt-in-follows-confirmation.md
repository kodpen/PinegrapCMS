---
name: opt-in-follows-confirmation
description: The upgrade step that brings the stored contacts to the double opt-in rule: which records it needs to act, what it writes, how it runs
module: opt_in_confirmation
---

## What is the rule?
- With double opt-in on, a form writes the person's yes to marketing e-mail only when they press the button on `confirm_subscription.php`. Owner (2026-12-24): `workflow/decisions-made-product-330.md`.
- `upgrade_2026_11_0_opt_in_confirmation()` brings the stored contacts to the same rule (`includes/fn/opt_in_confirmation.php`), once.

## Which records does the step need to act?
- Both of these, within a minute: the audit trail's `create` line of the contact, source `site`, with `opt_in` 1; and the consent log's `pending` row of a form for a group, with the token of the contact's address as it is now.
- And none of these: a `granted` e-mail row of the address or the contact at any time; a `refused` one since the contact was made; a later audit line that is no update, or that holds `opt_in` or `email_address`; a mailing list the contact is on; another opted-in contact of the address that the two records do not name as well.
- Without them it leaves the contact as it is. Nothing is guessed.

## What does it write?
- `opt_in` 0: with `opt_in_unasked` 1, or 0 where the address had refused (an earlier `refused` row, or another contact of the address at 0 without the mark).
- One consent log line a contact, purpose `marketing`, source `upgrade`: `pending`, or `refused`. It has the time the contact was made, so a confirmation link that is still open works.
- Source `upgrade` is not announced, not pushed to İYS and no sign of life for the retention rules.
- No mail, no audit line, no schema change.

## How does it run?
- The consent log by its primary key, 5,000 lines at a time; `config_text.opt_in_confirmation` holds the place, then `done`. The log line is written before the contact, so a run cut short takes the contact again without a second line.
- A site without a `pending` row of a form gets no `config_text` row; a missing table or column skips the step.
- 200,000 contacts, 5,000 of them changed, took 5.5 s on a sandbox (confirmed 1, 2026-12-25).

Tests: `tests/opt_in_confirmation_test.php` (SQLite).

Related: docs/memory/core/form-double-opt-in.md, docs/memory/core/consent-log-and-audit-trail.md, docs/memory/core/staff-answer-consent-rows.md
