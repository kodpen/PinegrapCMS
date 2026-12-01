---
name: bug-hunt-areas-counter-sale-2
description: Second bug hunt of the counter sale (Create Order, add_order.php, local_sale.php, local_order.php), 2026-12-01: four faults fixed in #12722, what was read clean
---

## What was the area?
- Area `counter-sale` of `bug-hunt-areas-15.md`, after the first hunt (`bug-hunt-areas-local-order-screen.md`, #12615). This one spent its reading on what that one had not: the payment ("Collect later", split, the cash right, a failed invoice), who may sell, the completion run on a sandbox (light, dark, 390 px).

## What did it fix? (#12722 names each with file and line)
- Every completed sale of a stock-tracked product crashed after its stock was taken: `pg_stock_oversold_warn()` walked a `db()` answer with `mysqli_fetch_assoc()` (`commerce/order-oversold-warning.md`). Checkout and marketplace imports met it too.
- "Collect later" stuck to the next sale, on the screen and in the session (`erp/erp-counter-sale-completion.md`).
- A failed invoice left the payment taken unrecorded without a word (same file).
- The empty cart's column headings jumped with the first scan (`commerce/counter-sale-cash-and-add-quantity.md`).

## What was read clean?
- Who may sell: the JSON gate and the screen's (`validate_ecommerce_access()`), the token checked once before the dispatch, the quick account behind the ERP right, the split behind the cash right, the cash right's warning (stated in `erp-counter-sale-completion.md`).
- The split's parts (`local_sale_split_parts()`, `splitParts()`, `refreshSplit()`), the received amount and change, `pg_local_order_pay_method()`, the done card and the recent-sales drawer.

## What is kept as it is?
- Collect later and a split's rest on a walk-in sale go to the walk-in account; the payment card names it ("Due today; the amount is owed on the account.").
- The panel tour can open over the till on a sandbox: the main menu's, not this screen's.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-local-order-screen.md
