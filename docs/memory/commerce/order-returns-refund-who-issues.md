---
name: order-returns-refund-who-issues
description: Who goes on from a refund to the ERP return invoice: only who may write in the ERP; the read-only accountant reads that an ERP user must issue it and stays on the order or the return (#24145)
module: returns
---

## Who is sent on to the return invoice after a refund?
- Who may save it: `pg_return_erp_hand_off($user)` is the ERP on and `pg_order_invoice_writer()` (role < 3, or `manage_erp` without `manage_erp_readonly`), the rule by which `validate_erp_access()` lets a form through.
- It is asked by View Order's refund window, its refund and its settled refund attempt, by View Return's note and its redirect (a return's rest too), and by the exchange card's link.
- Before (#24145, in 2026.4.10 too) it asked for the ERP right alone: an accountant refunded, Return an Invoice opened, and the save was refused after the money had gone.

## What does the read-only accountant see?
- View Order's Refund still lets them choose the lines (`pg_order_refund_by_lines()`), and says "The return invoice for … is not issued here: someone who uses the ERP must issue it after the refund." They stay on the order, or on the return.
- An order without an invoice, and money refunded earlier without a return invoice, say the same of their own case, the second without the link to the form (`erp_order_refund_dialog()`, `$issues`).
- The cancel window and a refund by a sum: `order-invoice-kept.md`.
- An assistant's refund card applied by them says it in its result (`ws_order_refund_told()`, `$readonly`).

## Which question is not this one?
- Whether somebody may read the ERP's records: `pg_picker_erp_rights()`. The bundle's price note names accounts by it.

Tests: `tests/returns_test.php`, `tests/erp_order_refund_test.php`, `tests/workspace_change_order_refund_test.php`.

Related: docs/memory/erp/erp-readonly-accountant-right.md, docs/memory/erp/erp-return-refund-hand-off.md
