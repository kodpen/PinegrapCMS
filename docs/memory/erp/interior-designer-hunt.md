---
name: interior-designer-hunt
description: Bug hunt of one flat furnished by an interior designer (2026-12-28, #22996), from the enquiry to the last invoice: approval e-mail, furniture order late and changed; what was fixed, read clean, left
---

## How is an interior designer's project entered?
- A sales quote for the furniture and the hours, a purchase order for each supplier, a private Workspace channel for the client's approvals and the tasks the hours are recorded on.
- One quote makes one invoice draft: the first part is that draft with fewer lines or hours; the later parts are invoices of their own.

## What did the hunt fix?
- A client whose approval link could not be e-mailed: the channel's "Ask for approval" form closed as if it had gone, and the card said "link sent". The form now names them and the card says "Could not be sent" (`docs/memory/workspace/approval-guests-wait-send.md`).
- A supplier's new day for the late sofa could not be written once the chairs had come in: the order stayed late for ever. The expected day alone now moves (`docs/memory/erp/erp-purchase-order-changed-later.md`).
- A sofa swapped on an order the supplier already had: the screen said only "saved". It now warns that the supplier has the old order.
- Tests: `tests/workspace_approval_unsent_test.php`, `tests/erp_purchase_order_expected_day_test.php`, `tests/erp_purchase_order_save_meanwhile_test.php`.

## What read clean (played on a sandbox)?
- Quote accepted, turned into a draft, billed in part: 16 of 40 hours; what is left unbilled is counted.
- An order in euro: the invoice draft takes the rate of its own day; a delivery in parts leaves the order `partial` with the rest to come.
- Another sofa delivered in place of the ordered one reads "Came instead".
- An approval whose text tags a product, a quote and a task: the client reads their words, never a tag's code.

## What was left?
- The external API still refuses the expected day of a partly received order (409): an issue of its own.
- Not walked: the enquiry form's photos, the board on the canvas, hours turned into a draft, the second and third invoice, the photo page. Earlier hunts read each alone.
- No purchase order is made from a sales quote: the furniture is typed again for each supplier. The product has no such step.

Related: docs/memory/erp/kitchen-made-to-order-hunt.md, docs/memory/erp/quote-revised-three-times-hunt.md, docs/memory/erp/erp-goods-bought-in-parts-hunt.md
