---
name: checkout-page-no-longer
description: A page that is no checkout any more (widget taken off, type changed, Recycle Bin, draft): its settings row stays and has no say in a submit; the site's rule, where the buyer is led back
module: checkout_next_page, offline_payment_offer
---

## When is a page a checkout?
- `pg_checkout_page_now($type_value, $page_id)` (`includes/fn/checkout_next_page.php`) answers: a classic page of the type, or a page that carries the type's widget on its own live layout or in a shared component on it (`pg_checkout_page_widget()`: components inside components, eight deep, and a common region made a component). A page in the Recycle Bin or in Drafts is none; nor is one whose component was deleted.
- An unpublished version is a page of its own and an earlier revision is not read: the live layout counts. A translation is the same page.
- Asked once per request; a page's layout is read once.

- Not counted: a checkout widget that reaches the page only through a pop-up, or through a `<cregion>` tag typed into a page region.

## What does the settings row of such a page say?
- Nothing. The row stays, so the page has its settings again once the widget, the type or the page is back.
- Architect (2026-12-25): a submit that names a page which is no checkout is not served by that page's settings at all; it gets the site's rule, as an order with no page does.
- Not only offline payment: custom fields and forms, terms page, account switch, hooks, receipt e-mail and next page (`pg_checkout_page_serves()` in `express_order.php` and `submit_order.php`). The order keeps no checkout page (`orders.checkout_page_id` 0).
- The note on Payment methods lists the pages the same function accepts.

## What about a buyer who has the page open?
- The order goes through by the site's rule. When something has to be corrected, `pg_checkout_back_page_id()` leads to the site's checkout page of the same type, where what was typed stands, or to the cart when there is none; the cart shows the sentence (`pg_checkout_gone_tell()`).
- A page in the Recycle Bin stays "not found" for a buyer (`platform/page-number-in-request.md`).

## And an order already at the payment service?
- It finishes as it began: the visitor's return is served by the page its submit was served by (`placed_by_page_id` in the session), and the service's own message reads the page the order kept.
- An order already placed keeps its page's receipt settings: a renewal's receipt still reads the row (`checkout-page-settings-row.md`).
- PayTR's failure address still names the page the order was sent from.

Tests: `tests/checkout_page_no_longer_test.php`, `tests/offline_payment_offer_test.php`.

Related: docs/memory/commerce/offline-payment-offered.md, docs/memory/commerce/checkout-page-settings-row.md, docs/memory/commerce/checkout-cart-and-order-next-page.md
