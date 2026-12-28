---
name: decisions-made-schema-140
description: Decisions made, schema part 140 (2026-12-28): an account's opening balance stored as several lines, each with the old document's number and due date; the owner's yes to its schema step
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-139.md`.

## May an account's opening balance be stored as several lines? (owner, 2026-12-28, agent channel poll, message 12076)
- Before: a firm that moves its books to the ERP could enter last year's unpaid invoices only as one opening amount, so what a customer owes was not aged from the true due dates.
- The poll named the lines, their readers and "a schema step"; he chose "Şimdi başlasın, yetişirse bu sürüme".
- Decided: the schema step that stores an opening balance's lines is approved, in 2026.11.0 if its PR is green by 2026-12-30, else in the version after.
- Shape: one migration step of the open version with the idempotent helpers, `baseline.sql` the same, run twice. Nothing is filled in: an account with one amount and no lines stays as it is.
- Only the lines' own fields are approved: the old document's number, its date, its due date, amount and side, with the account they belong to. The architect confirms the exact table and columns before the step is written.

Related: docs/memory/erp/erp-till-opening-lock.md
