---
name: refusal-outlives-contact
description: A marketing refusal belongs to the address, not to the contact: what the three imports ask before they opt anybody in, which answers count, when a file's yes counts over an earlier file's no
module: marketing_refusal
---

## What does an import ask before it opts somebody in?
- `pg_marketing_refused_before($address, $channel, $file_yes)` (`includes/fn/marketing_refusal.php`): is the last answer recorded for the address a refusal? A refusal outlives the contact it was given for: the new contact comes in opted out.
- Import Contacts and Import Users ask through `pg_contact_import_hold_refusal()`, the shop import (Shopify, Wix) in `pg_import_write_contact()`; marketing SMS asks the same with channel `sms`. Asked before the contact is written, for a yes alone.
- Contacts on file, an empty cell and a person who ticks the box themselves (a new answer) are not touched.

## Which answers count?
- The consent log by the address's token: `granted` and `refused`; `pending` is no answer.
- What staff or an application set on the contact (e-mail only): the log has no row for it, so it is read from the audit trail (`contact` lines of source `panel` or `api` that change `opt_in`), by the address in the line's label. A no uploaded for a contact on file is such a line.
- An erasure of personal data: a refusal at its time, by the tokens its audit line keeps (`person`, and `others` for more addresses), without those left with another person's records (`marks`). There is no other list of erased addresses. A later answer of the person counts again; a file's never.
- `pg_marketing_answers_refuse()` (pure) puts them in order of time.

## When does a file's yes count?
- Over a no another file gave, when the contact that no was written for is gone and the new file says a clear yes for the row. Such a no is left out first, so it hides no refusal given before it.
- Never over a no of the person or of staff, also when a file's answer was written after it.
- The switch of a file without the column counts over no refusal at all, a file's included.

## What is written and said?
- `opt_in` 0 without the mark `opt_in_unasked`; no consent row, neither granted nor refused, as nobody answered again.
- One count in the result: "Contacts imported as opted out, because their e-mail address opted out earlier". The shop import's report has the same sentence and one for SMS (`email_held`, `sms_held` of `counted`); no address is listed.

## What does it cost?
- The staff's answers and the erasures are read once a request, the log by `idx_person` a row. 10,000 rows took 0.8 s with 200,000 lines in each of the two tables (sandbox, 2026-12-25).

## What is left?
- A refusal recorded for a contact without an address (an SMS stop word): there is no address to ask by. The campaign's own check by number stands (`platform/sms-campaigns.md`).
- A contact Create Contact made with the switch off has no answer line of its own.
- Audit lines past the trail's keep period are gone; the log's last line of a person stays (`privacy-log-retention.md`).

Tests: `tests/import_refusal_test.php` (SQLite).

Related: docs/memory/core/contact-import-opt-in.md, docs/memory/core/import-users-opt-in.md, docs/memory/platform/import-sms-consent.md, docs/memory/core/personal-data-erasure.md
