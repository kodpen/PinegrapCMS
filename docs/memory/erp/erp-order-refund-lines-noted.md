---
name: erp-order-refund-lines-noted
description: The order screen's refund by lines notes the lines it gave back on order_refunds.notes (lines:, or lines@<invoice>: when invoiced), so no line is refunded twice (#7129, #17070)
---

# Refund by lines: lines noted

## What is noted?
The order screen's refund by lines (`pg_order_refund_send()`, ERP on) with source `order` (no issued ERP sales invoice) writes `erp_order_refund_lines_note()` on its `order_refunds` row, after the points marker: `Reward points taken back: 40 lines:101=1,-1=1`.
Ids are the refund line ids: `order_items.id`, `-1` shipping, `-2` surcharge. Source `invoice` notes the invoice's line ids under that invoice, `lines@77:501=1`, beside `points-lines:` for the reward points count (`commerce/store-credit-points-take-back.md`, #10694). Each reader takes its own marker only: `lines:`, `lines@<id>:` and `points-lines:` can stand in one note.

## How is an invoiced order's line counted?
- Architect (2026-12-20, agent channel message 4574): given back is the larger of what refunds noted and what return invoices that stand took back, never their sum: in the usual flow both name the same pieces. A cancelled return no longer counts; the noted refund still does, its money went to the card (`erp_order_refund_invoice_lines()`, PR #17066).
- Where the notes say more, the returned figures are left out and the rest is taxed at the line's rate.
- Architect (2026-12-20, agent channel message 4592): refunds noted on an invoice keep counting once it is cancelled: on the order's own lines, and on a new invoice's (`erp_order_refund_noted_lines()`, PR #17066). Notes on the order's own lines before invoicing land on the invoice too.
- The invoice's lines stand for the order's by position and product (`erp_order_refund_align()`). Limit: an invoice written or changed by hand, or an order changed since, does not line up and carries nothing over.
- Known limit: a noted refund without its return and a return written in the ERP for other pieces of the same line count as the larger, so fewer pieces read as given back than were.
- Symptom fixed (#17070): before the return invoice was saved, a second refund (another tab) refunded the same line again.

## How is it read?
The order's profit ties a refund to its return invoice by the same notes (`erp-order-profit-returns.md`).
`erp_order_refund_lines()` reads `notes` of the order's `refund_type = 'refund'` rows through `erp_order_refund_lines_noted()` (pure, sums per id) and passes them to `erp_order_refund_order_lines()` as `returned_qty`; `remaining_qty` is the rest (never below 0). A second refund of the same line is refused by `erp_return_build()` ("You cannot return more than was sold"), so `pg_credit_points_lines_refunded()` does not take its points twice.

## Why are the taxes left out on a line given back in part?
Only quantities are noted, not the tax given back. With `returned_tax = 0` the piece that empties the line would take the whole line's tax again; left out, its rest is taxed at its rate like any piece. A line with nothing noted keeps the three zeros (`erp-return-documents.md`, #1073).

## What about older refunds and sites without the column?
Rows written before the change carry no marker and stay uncounted (the old behaviour). Without `order_refunds.notes` (`pg_schema_has()`) nothing is noted or read. Decision: `workflow/decisions-made-product-32.md` (option A, no schema change). Tests: `tests/erp_order_refund_test.php`.

## Symptom fixed
Line A 100, line B 300: a refund by lines of A was accepted again while money was left on the order, and A's reward points were taken back twice.
