---
name: bug-hunt-areas-erp-settlement
description: The bug hunt of ERP settlement (2026-12-10): closing invoices with received money; the two faults fixed, what was read clean and what was left
---

## Which area was hunted?
- `includes/erp/settlement.php` (allocation of receipts to invoices, no automatic matching) and its callers: the receipt screen (`erp_receipt.php`), the invoice screen's Remove allocation (`edit_erp_invoice.php`), `erp_post_receipt()` and `erp_txn_unsettle_all()` (`cash.php`), the order card's cancel step. `includes/erp/ledger.php` was read only.

## What did the hunt's PR fix?
- A late allocation saved while its receipt was being cancelled closed the invoice with money that had been turned round: the reversal was asked only before the transaction. `erp_settlement_allocate()` now locks the till row, the lock `erp_receipt_cancel()` takes, and asks again (`erp/erp-settlement-allocation-refusals.md`).
- Record a Receipt opened with a draft's `invoice_id` allocated the money to the draft; deleting the draft left the allocation holding the receipt's money. A draft has no open amount and the receipt refuses it.

## What was read clean?
- Re-allocating the same pair replaces the figure (unique key); the receipt screen adds what the pair holds before it asks.
- Remove names its owner on both screens; a gift card allocation and one of a cancelled invoice are refused.
- `paid_total` and `status` are derived; the payment date is cleared when a closing receipt goes; the FX difference is reversed when a foreign invoice leaves paid.
- The read-only accountant: every POST is refused by `validate_erp_access()`.

## What was left?
- Two removals or a removal and an allocation of the same pair at the same moment are not locked: the worst case is an allocation smaller than typed, shown on the screen. Not changed.
- No database run: the fixes are pinned by `tests/erp_settlement_allocate_lock_test.php` and `tests/erp_settlement_draft_test.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-invoice-settlement.md
