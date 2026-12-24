---
name: erp-purchase-order-other-product
description: Another product on a purchase invoice line made from a purchase order: replacement or wrong delivery, how the answer is kept in source_line without a column, what an unasked or older line reads as
---

## What happens when a line from a purchase order gets another product?
- The draft's screen asks on the line: "A replacement" or "A wrong delivery" (issue #19471). Before, the order read "Received in full" for a product that never came, and Stock Planning no longer counted it as on its way.
- Architect (2026-12-24): a replacement counts for the order's line and the order's "Goods received" names what came instead; a wrong delivery drops the line's tie, and the order goes on waiting.
- Another variant of the same product is another product. A line without a product, on the order or on the invoice, is not asked about and counts by its key alone. Picking the ordered product again takes the question away.
- Save Draft takes an unanswered line; "Issue the Invoice" is refused on that line until it is answered.

## Where is the answer kept?
- In `erp_invoice_items.source_line`, as one letter behind the order line's key: `r` a replacement, `w` a wrong delivery (`includes/erp/source_line.php`). An order's keys are hexadecimal, so neither letter is part of one; a key the order really has wins over the reading with a letter.
- No letter and another product: nobody was asked. That line counts neither as received nor as on a draft.
- `w` stays only while the invoice is a draft, so the answer can still be changed. When it is issued, `erp_purchase_order_settle_lines()` empties the key of a wrong delivery and of a line nobody was asked about.
- Whatever compares the column with an order's keys reads it through `erp_source_line_read()`, never with a plain `=`.

## What does an invoice issued before this read as?
- Its line has another product, a key and no letter, and it goes on counting as received: since then an issue empties such a key, so only an older invoice can look like this.
- Why: an update must not reopen closed orders, nor make Stock Planning wait for goods a supplier replaced long ago. "Goods received" names the other product there too, so the owner sees it.

## What does the API take?
- `lines[].purchase_order_replacement` (true or false) beside `lines[].purchase_order_line` on a purchase invoice draft. Left out or false with another product: the line does not count as received. A wrong delivery is sent without `purchase_order_line`.
- An order's line lists what came instead in `received_instead`.

## What follows the same rule?
- The order's screen, its status, the next draft made from it and Stock Planning's units on their way all read `erp_purchase_order_quantities()`; the API's list reads the same function's sums. A cancelled purchase invoice counts for nothing, replacement or not.
- Tests: `tests/erp_purchase_order_other_product_test.php`.

Related: docs/memory/erp/erp-purchase-orders.md, docs/memory/erp/erp-stock-plan-forecast.md
