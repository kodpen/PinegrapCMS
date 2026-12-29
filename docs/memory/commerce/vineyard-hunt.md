---
name: vineyard-hunt
description: Bug hunt of a vineyard's autumn (2026-12-28): tasting visits for groups, a visit moved for rain, a voucher, the harvest sold ahead, the buyer's age, bottles sold at the door; fixed, read clean, left
module: order_view
---

## Which story did the hunt walk?
- A vineyard books tasting visits, sells its harvest months before it is delivered, asks the buyer's age and sells bottles to its visitors at the door. Walked on a sandbox: site checkout, receipt, mails, View Order, invoice, cancellation, counter (#22978).

## What did it fix?
- The review request asked about a visit or a pre-order still to come: `product-review-request-left-out.md`.
- A required check box with no line in Value Options was saved and made the product impossible to buy: `ui/field-form-checks.md`.
- A pre-order sold at the counter was named nowhere. The cart line says "Pre-order, ships from …" (`local_sale_line_notes_html()`), and so do View Order's line without an address and the printed order's lines, with or without one (`pg_order_view_preorders()`).
- The counter sold a product with a product form without a word. The cart line says "Has a product form, which is not filled in here.", as Paste a list did. The till still asks nothing itself: whoever sells checks the age.

## When does the panel name a pre-order's day?
- `pg_order_view_preorders($order_id, $counter)`: a complete or exported order, a line whose pre-order still waits, not sent in full. The day is the product's own now, not the day of the sale.
- View Order's lines with an address have their pill from `pg_pack_order_view_states()`; `$counter` true reads the others only, so none has two.

## What read clean?
- Nine visitors where eight fit: the site cuts the line to 8 with a notice; the counter's date list says "Not enough left · 8 left".
- Moving a visit: the dates offered, the e-mail with the time before and now. A visit paid by gift card; cancelling it says the card's part is not given back by itself and offers store credit.
- The harvest: receipt, e-mail and legal documents carry its day, no stock is taken, "Mark as shipped" sends the bottles alone and says how many units keep waiting, the invoice of a part-sent order is right.
- The age question: an empty box or date is refused, the answers are on the receipt and in the e-mail.

## What is left?
- A pre-order sold at the counter still counts as handed over (units to send, stock waiting, the buyer's cancellation): issue #23006, needs a decision.
- The "Order Shipped" e-mail says the order has been shipped while pre-ordered units wait: `preorder-classic-pages.md`.
- Not walked: "Fewer pieces" of a visit, the withdrawal from a pre-order.

Tests: `order_preorder_notes_test.php`, `counter_sale_line_notes_test.php`, `review_request_left_out_test.php`, `field_form_test.php`.

Related: docs/memory/commerce/preorder-classic-pages.md, docs/memory/commerce/counter-sale-overview.md, docs/memory/commerce/wine-shop-hunt.md
