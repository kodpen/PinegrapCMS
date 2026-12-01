---
name: bug-hunt-areas-order-returns
description: The second bug hunt of order returns (2026-12-01, PR #12764): the return invoice and its cancel pressed twice, what was read clean, the screens opened on a sandbox
---

## Which area was hunted?
- Order returns: `order_return.php`, `add_return.php`, `add_erp_return.php`, `view_return.php`, `view_returns.php`, `return_reminder_job.php`, `includes/fn/returns.php`, and the return invoice core `includes/erp/returns.php` (`erp_returnable_lines()`, `erp_return_build()`, `erp_invoice_return()`, `erp_invoice_cancel()`).
- The first hunt (`bug-hunt-customer-returns.md`, PR #10647) read the request, the refund and the reminder; this one spent its reading on `add_erp_return.php` and the ERP return, which no hunt had read.

## What did the hunt's PR fix?
- A double click of Create the Return (or two tabs) issued two return invoices for the same goods: the lines were read before the transaction. `erp_invoice_return()` now locks the parent invoice `FOR UPDATE` and reads and builds the lines again under the lock (`erp/erp-return-screen.md`).
- Two presses of Cancel on a return or an invoice each posted a reversal and gave a return's quantities back twice. `erp_invoice_cancel()` locks the document and asks "already cancelled" and "a return against it" again under the lock.
- Tests: `tests/returns_hunt_2_test.php`.

## What was read clean?
- `add_erp_return.php`: single values, the preset quantities from the refund hand-off (capped by what is left, other lines 0, credit lines filled in proportion), the store's decimal mark, the refusal before drawing or reading, back to the order.
- The refund plan's ERP map and amount, the split and its caps, the driver call's revert, the cancelled order's refusal; the customer's withdraw and shipped moves and the label download's owner check; the staff form's order lookup; the reminder's claimed stamps.

## Which screens were opened?
- Returns list, a return in requested, shipped and received, Record a Return Request (number and order form) at 1440 and 390 px, light and dark, on a sandbox: no layout fault.
- The list's last column scrolls sideways at 1440 px: the list driver keeps cells on one line and scrolls the middle columns by design, so no fault.

## What was left?
- A return never puts stock back without the ERP: a missing feature, not a fault (`decisions-made-schema-33.md` names only the ERP restock).
- A partial return pressed twice while enough is left still makes two documents.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-customer-returns.md
