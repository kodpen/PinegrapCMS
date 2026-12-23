---
name: checkout-incomplete-step-page
description: Order preview sent back because shipping or billing information is incomplete: which page opens when the one kept in the session was deleted or lies in the Recycle Bin
module: checkout_next_page
---

## Where does an incomplete order go from Order Preview? (`submit_order()`)
- An incomplete recipient: the shipping address page kept in the session, with `?ship_to_id=`. Incomplete billing information, on Purchase Now and on a payment's return (#18935: before, on a return only, and a cart opened through its link was placed with no name or e-mail from a bookmarked order preview): the kept billing information page. A site with neither a billing nor an express order page sells from the order preview without them. The error stands on that page's form.
- When that page was deleted or is in the Recycle Bin, `pg_checkout_next_page_id()` finds the site's live page of the step; else an express order page, without `?ship_to_id=` and with the error on the `express_order` form; else the cart (`pg_sw_cart_url()`), error on the `shopping_cart` form.
- Coming from Express Order, the shopper goes back to the page that was submitted.

## What was the symptom?
- The stored name was followed: a page in the Recycle Bin (`pgbin_<id>_<name>`) answered 410, a deleted one sent the shopper to the home page without the message (#18783).

Related: [[checkout-step-next-page]], [[checkout-cart-and-order-next-page]]. Tests: `tests/submit_order_incomplete_step_test.php`.
