---
name: erp-settlement-change-day
description: An allocation of a closed period is never rewritten: a change is a row of the first open day (erp_settlements.changed_on); one function writes, one file reads (#20511)
module: erp_settled
---

## What happens when an allocation of a closed period changes?
- It stays as it was filed; the difference is a row of its own on the first open day (`erp_fx_open_day()`), above 0 for added, below 0 for taken back. The decision and its reason: `workflow/decisions-made-schema-104.md`.
- The aging and the ledger as of the lock date stay the same to the cent. Before, "Remove allocation", "Free … from this invoice" and a confirmed refund were refused for such an allocation, while allocating a receipt of a closed day wrote into that day, and a bounced cheque deleted the filed row.

## How is a row read?
- `changed_on` is the zero date on the allocation itself, the day of the change on the others; a change's `doc_date` is that same day, so a sum up to a day needs no other condition. Unique key: `uniq_target_day` (`invoice_id`, `opening_txn_id`, `account_txn_id`, `changed_on`); exactly one of the first two is filled (`erp-opening-balance-lines.md`).
- One row says nothing alone. Every query takes its SQL from `includes/fn/erp_settled.php`: `pg_erp_settled_sql()` (a sum, also as of a day), `pg_erp_settlements_sql()` (what stands, a row a pair; one taken back whole is left out), `pg_erp_settlement_days_sql()` (each day by itself: the late fee, the held money, a deposit's statement).
- The id of a pair is that of its first row: the buttons, the API and Xero's pairings name it, and it stays the same through every change.
- A row is not even a sign that there is an allocation: one taken back whole leaves two rows that come to 0. The receipts offered for an order's store credit left such a receipt out (`erp-store-credit-receipt-tie.md`).

## How is one written?
- Only by `erp_settlement_write()` (`includes/erp/settlement.php`), which `erp_settle()` and `erp_unsettle()` call with what is to stand. It alone asks the period lock.
- The newest row takes the difference while its day is open, and goes when nothing is left of it. When its day is closed a new row is written. An allocation of an open day is corrected in place, as before.
- Taken off and put back while the day of the take-back is open leaves no trace: that row goes, and the money counts from the filed day as if it had never been off.
- A new allocation is dated the receipt's day, or the first open day when that one is closed. The invoice's own day is not asked.
- Until the software update has run there is no column: a change of a closed allocation is refused with the lock's sentence.

## What does the lock still refuse?
- Entries of the ledger: cancelling a receipt of a closed day, and taking a closed remainder back (`erp-close-remainder.md`).

## What do the screens show?
- The invoice's Settlement table and the receipt's Allocations: the row keeps its filed date, the Amount is what stands, and each change is a line under it ("12/01/2026: $65.00 taken back"). One taken back whole stays in the list at 0 without a Remove button.
- The question before Remove says that the books of its day are closed and on which day it is taken back (`erp_settlement_closed_note()`).

## What is not done?
- Xero and QuickBooks are not told of a change made after the receipt was sent: a job of its own.

Tests: `tests/erp_settlement_change_day_test.php` (also keeps the one reader and the one writer).

Related: docs/memory/erp/erp-invoice-settlement.md, docs/memory/erp/erp-period-lock.md
