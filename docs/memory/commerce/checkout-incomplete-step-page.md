---
name: checkout-incomplete-step-page
description: Order preview sent back because shipping or billing information is incomplete: which page opens when the one kept in the session was deleted or lies in the Recycle Bin
module: checkout_next_page
---

## Where does an incomplete order go from Order Preview? (`submit_order()`)
- An incomplete recipient: the shipping address page kept in the session, with `?ship_to_id=`. Incomplete billing information, on Purchase Now and on a payment's return (#18935: before, on a return only, and a cart opened through its link was placed with no name or e-mail from a bookmarked order preview): the kept billing information page. The error stands on that page's form.
- When that page was deleted or is in the Recycle Bin, `pg_checkout_next_page_id()` finds the site's live page of the step; else an express order page, without `?ship_to_id=` and with the error on the `express_order` form; else the cart (`pg_sw_cart_url()`), error on the `shopping_cart` form.
- Coming from Express Order, the shopper goes back to the page that was submitted.

## What about a site without a page for the billing details?
- A kept page that takes no billing details (the order preview set as the cart's next page) counts as none: `pg_checkout_billing_page_id()` (`order-without-billing-page-hunt.md`).
- With neither a billing nor an express order page it sells from the order preview without them. The same condition holds on a payment's return, for every service: `pg_payment_return_gate()` has already tied the return to the payment this visit started for this order.
- `orders.billing_complete` stays 0 on such an order: the cart counts read it (`sales-watch-flow.md`). What a buyer nobody asked about marketing mail gets (`order-opt-in-nobody-asked.md`) is written on the way out only.
- With such a page the return is still refused when the details were emptied meanwhile: the shopper fills them in and presses Purchase again, and Stripe and Pay With Iyzico then complete on the money already taken.

## What was the symptom?
- The stored name was followed: a page in the Recycle Bin (`pgbin_<id>_<name>`) answered 410, a deleted one sent the shopper to the home page without the message (#18783).
- On a site without such a page every return was refused for billing details and led to the cart, with nothing there to fill in. Stripe with a bank step and Pay With Iyzico had taken the money by then; an order through PayPal or iyzico 3-D Secure could never be finished.

Related: [[checkout-step-next-page]], [[checkout-cart-and-order-next-page]]. Tests: `tests/submit_order_incomplete_step_test.php`.
