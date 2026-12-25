---
name: refusal-outlives-contact
description: A marketing refusal belongs to the address, not to the contact: what the imports and Create Contact ask before an opt-in, which answers count, when a file's yes does
module: marketing_refusal
---

## What does an import ask before it opts somebody in?
- `pg_marketing_refused_before($address, $channel, $file_yes)` (`includes/fn/marketing_refusal.php`): is the last answer recorded for the address a refusal? A refusal outlives the contact it was given for: the new contact comes in opted out.
- Import Contacts and Import Users ask through `pg_contact_import_hold_refusal()`, the shop import (Shopify, Wix) in `pg_import_write_contact()`; marketing SMS asks the same with channel `sms`. Asked before the contact is written, for a yes alone.
- Create Contact asks for every choice, also where the no was a file's (`create-contact-opt-in.md`).
- Contacts on file, an empty cell and a person who ticks the box themselves (a new answer) are not touched.

## Which answers count?
- The consent log alone, by the address's token: `granted` and `refused`; `pending` is no answer. The person's own, staff's and an application's, and an erasure of personal data are there alike (`staff-answer-consent-rows.md`).
- For SMS also by the row's phone number: an erasure keeps a refusal for a number.
- A no uploaded for a contact on file is staff's answer (source `panel`). After an erasure a later answer of the person counts again; a file's never.
- `pg_marketing_answers_refuse()` (pure) puts them in order of time, then id.

## When does a file's yes count?
- Over a no another file gave, when the contact that no was written for is gone and the new file says a clear yes for the row. Such a no is left out first, so it hides no refusal given before it.
- Never over a no of the person or of staff, also when a file's answer was written after it.
- The switch of a file without the column counts over no refusal at all, a file's included.

## What is written and said?
- `opt_in` 0 without the mark `opt_in_unasked`; no consent row, neither granted nor refused, as nobody answered again.
- One count in the result: "Contacts imported as opted out, because their e-mail address opted out earlier". The shop import's report has the same sentence and one for SMS (`email_held`, `sms_held` of `counted`); no address is listed.

## What does it cost?
- One read of the log by `idx_person` a row.

## What is left?
- A refusal recorded for a contact without an address (an SMS stop word): there is no address to ask by. The campaign's own check by number stands (`platform/sms-campaigns.md`).
- A contact Create Contact made with the switch off before #20450 has no row.
- A merge that turns the contact that stays off writes no e-mail row for its address.

Tests: `tests/import_refusal_test.php` (SQLite).

Related: docs/memory/core/staff-answer-consent-rows.md, docs/memory/core/contact-import-opt-in.md, docs/memory/core/import-users-opt-in.md, docs/memory/platform/import-sms-consent.md, docs/memory/core/personal-data-erasure.md
