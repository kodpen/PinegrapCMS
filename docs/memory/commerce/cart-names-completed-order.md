---
name: cart-names-completed-order
description: "Your order was received" over the cart, Express Order and Order Preview for 30 minutes (#17982): when it is drawn, where its receipt link leads, the shop off, what leaves no trace
module: completed_order_line
---

## What does the shopper see?
- One line at the top of Shopping Cart, Express Order and Order Preview, classic and designed: "Your order 1010 was received." with "View your receipt" (without the number when the order has none). It stands over an empty cart and over one filled again: the second order is what it prevents.
- Symptom fixed (#17982): the checkout's answer was lost on the way, the shopper came back to "No items have been added." and nothing said that the order was placed.

- The number is there since #23263: over the next order's payment form the line stood above "Your card was declined." and read as if that order had been received.

## When is it drawn?
- `pg_completed_order_line()` (`includes/fn/completed_order_line.php`, loaded with `require_once` where it is needed) reads the session's `completed_order_id`. The order must be `complete` or `exported` (not cancelled) and its `orders.order_date` less than 30 minutes old (`PG_COMPLETED_ORDER_LINE_SECONDS`).
- The completion itself writes `order_date`, so the session keeps no second value for the time.
- Never in an e-mail, the editor's Preview, the SEO pass or the search index. The answer is marked `pg_page_cache_personal('completed_order')`; the session key alone already bypasses the page cache.

## Where does the link lead?
- To the next page of the checkout page the order names (`orders.checkout_page_id`) with `?order_id=`, as a completed checkout does. That page's own access rule decides; no page, no link.
- `pg_completed_order_next_page_id()` takes the next page from the row `pg_order_checkout_page_row()` reads, for a classic and a designed checkout page alike (docs/memory/commerce/checkout-page-settings-row.md).

## What with the shop off?
- The line is the only thing those pages draw. The classic Order Receipt opens, and so does a page with the designer's order view widget, so both are linked; any other next page gives the sentence without the link (`pg_completed_order_receipt_opens()`).

## Where is it put?
- Classic pages: in front of the page's output in `get_shopping_cart()`, `get_express_order()` and `get_order_preview()`, not in the layout templates, so a layout a site saved earlier has it too.
- Widgets: after the Messages node (cart, order preview), first in the container (express order).

## What is not covered?
- An order completed by the payment service's message leaves no `completed_order_id`: the cart is empty without the line until the visitor returns (`payment-return-after-message.md`).
- Billing Information and the two shipping pages do not draw it.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/commerce/payment-return-after-message.md, docs/memory/platform/page-cache-gate.md
