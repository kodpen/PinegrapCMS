---
name: offline-payment-offered
description: When a checkout offers Offline Payment: the "Only on specific orders" box, the page's flag, the order; the designed checkout's switch, a copied page, what the settings name
module: offline_payment_offer
---

## When is an order offered offline payment?
- While "Offline payments" is on and one of these holds: "Only on specific orders" is off, the checkout page says always, or staff allowed it for the order (`orders.offline_payment_allowed`). `pg_offline_payment_offered($page_always, $order_allowed)` (`includes/fn/offline_payment_offer.php`) is the one answer: the designed checkout, Express Order, Order Preview and `submit_order.php` ask it, so what is not drawn is refused when posted.
- The order's currency, a recurring line and the account ("Put it on my account") are asked beside it as before (`payment-method-lists.md`).

## What does a designed checkout page say?
- Its `express_order_pages.offline_payment_always_allowed`. The row is written once, when the page is first drawn or its Terms Page is set: 1 while the box is off, else 0 (`pg_offline_payment_first_flag()`). No later view changes it, so a page that offered it to everybody before goes on doing so, and turning the box on changes no page.
- Before (issue #20577), every view wrote 1 while offline payments were on: the box had no effect there.
- Architect (2026-12-25): the page's flag is the truth; no setting of a running shop is changed. A new shop starts with the box off (`baseline.sql` and the classic sample site).

- A page that is no checkout any more (widget taken off, type changed, Recycle Bin, draft) says nothing, though its row stays: `checkout-page-no-longer.md`. A draft opened by staff draws what its submit is given (`pg_checkout_page_drawn_always()`); the designer's Preview draws the page as it will be on the site.

## What does the designer's switch do?
- Express Order Settings › Offline payment. The widget holds `offline_payment_always_allowed` only once somebody used the switch: no key means never touched, and the page's row decides; the switch then shows what the open page's row says (`list_all_pages`, `offline_always`).
- A key wins over the row at once, for the submit too (`pg_checkout_page_offline_always()`), so a page left open in a browser is refused after the switch was turned off; the next view writes it into the row. The Order Preview widget's setting is read the same way, and its switch shows the page's row the same way (`stored`, #23544).

## What does the box do on the classic pages?
- With the box off every order is offered it, also an order made while the box was on or one staff unticked. Before, the classic pages read only the order's own flag, which an order takes from the box when it is made.

## What else follows the flag?
- The product page's Checkout Options table names it only where a checkout would offer it: `product-page-payment-ways.md`.
- A copy of a designed checkout page takes its original's whole row, its Terms Page too (`pg_page_copy_type_settings()`); an imported design has none and starts by the box.
- Payment methods in Site Settings › Ecommerce names, with a link, the pages that offer it on every order while the box is on (`pg_offline_payment_always_pages()`, which asks `pg_checkout_page_offline_always()` for each).
- The designed checkout has no box for staff: `express_order.php` leaves the order's own permission as it is there. Before, a member of staff who submitted the order took it away.

Tests: `tests/offline_payment_offer_test.php`.

Related: docs/memory/commerce/payment-method-lists.md, docs/memory/commerce/offline-payment-hunt.md, docs/memory/commerce/cart-widget-payment-plan-and-gates.md
