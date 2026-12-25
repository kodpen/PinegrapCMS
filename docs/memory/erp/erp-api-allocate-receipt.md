---
name: erp-api-allocate-receipt
description: The Site API and MCP put a receipt's open money on invoices, take an allocation off and free what a return left: allocate, unallocate, free-over-allocated; no money mark, all or nothing (#19869)
---

## How does an application match money that is already recorded?
- `POST /erp/receipts/{id}/allocate` with `allocations`, a list of `{invoice_id, amount}`: "Allocate to open invoices" of the receipt's screen. The amount comes on top of what the receipt already holds on that invoice, as the figure typed on the screen does.
- `POST /erp/receipts/{id}/unallocate` with `invoice_id`: "Remove allocation". A receipt has one allocation an invoice, so the invoice names it.
- `POST /erp/invoices/{id}/free-over-allocated` with `amount` and, for one receipt alone, `receipt_id`: "Free … from this invoice".
- Before (#19869) a payment over three invoices, or one recorded before its invoice, could only be cancelled and recorded again, which moved its date and its till line.
- The code is `includes/erp/api_allocations.php`; the writes are the screen's own (`erp-invoice-settlement.md`, `erp-free-over-allocated.md`).

## Why do they carry no money mark?
- Architect (2026-12-24), issue #19869: they are bookkeeping. No till and no money moves; they say which invoice money already received pays. The rule of 2026-12-11 closes what moves money (`api/api-moves-money-path.md`). The scope is `erp_cash:write` and the owner needs the ERP cash right.

## What does a list do when one line is refused?
- Nothing is written: every line is judged under the locks before the first write, and all are written in one transaction. The refusal names the line (`allocations[1].amount`). The screen saves line by line instead, as a person sees which line stayed.
- The locks are taken for the whole list at once, in the order of `erp-lock-order.md`; line by line, the second invoice would be locked after the account.

## What does the answer name?
- `receipts` (each with `unallocated`, what is still open on it), `invoices` (`open`, `over_allocated`, `status`, `currency`) and `orders_waiting`, the orders that wait for their payment again.
- `unallocated` is also in every read of a receipt; 0 for a cancelled one and for a bounced cheque's, as the screen shows it.

## Which amount does free-over-allocated take?
- The figure that can be freed now. It is `over_allocated`, less the part standing on a receipt of the closed period; any other amount is refused and the refusal names the figure, as the screen's question carries the one it showed.

## What is refused?
- A draft, a return, another account's invoice, another currency, a closed invoice, a cancelled receipt, a bounced cheque, a deposit to be given back (`erp-held-deposit.md`), more than is open on either side: the screen's sentences.
- Unallocate and free: a receipt dated in the closed period (422 `period_locked`). Allocating one is not refused, as on the screen: its money may pay an invoice of the open period.
- A gift card's allocation stands on no receipt, so no route reaches it; it goes with its invoice.

## Why is there no suggestion?
- `erp_settlement_suggest()` stays the screen's: a client reads the open invoices with `GET /erp/invoices` and decides itself.

Tests: `tests/erp_api_allocations_test.php`.

Related: docs/memory/erp/erp-api-dry-run.md, docs/memory/api/api-idempotency-key.md
