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
- No new table. `erp_account_transactions`, one row a line with its own amount and direction as now: `opening_number` VARCHAR(32) NOT NULL DEFAULT '' (the old document's number, free text), `opening_date` and `opening_due_date` DATE NOT NULL DEFAULT '0000-00-00'. A real due date makes the row a line; `doc_date` stays the day the books start; no new key.
- `erp_settlements`: `opening_txn_id` BIGINT(20) UNSIGNED NOT NULL DEFAULT 0 (the line the money was put on; `invoice_id` is then 0), KEY `idx_opening` (`opening_txn_id`), and UNIQUE KEY `uniq_target_day` (`invoice_id`, `opening_txn_id`, `account_txn_id`, `changed_on`) in place of `uniq_pair_day`, built before the old one goes.
- What is open on a line is its amount less its settlements; no stored total or status. Nothing beyond these four columns and two index changes is approved.

Related: docs/memory/erp/erp-till-opening-lock.md
