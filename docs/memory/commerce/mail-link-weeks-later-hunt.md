---
name: mail-link-weeks-later-hunt
description: Bug hunt (2026-12-23): what an e-mail's link shows when it is opened weeks later: seven faults fixed (cart, ticket, booking, invoice, quotes, subscriptions), the shared way on, what was read clean
module: mail_link_landing
---

## What was wrong?
- Cart reminder (`?r=`) on the designed cart and express order pages: a cart ordered or removed meanwhile showed only "Your cart is empty". Now a notice says which (`pg_cart_link_note()`).
- `tickets.php`: a past event's ticket read "Valid", asked for its QR at the entrance and offered "Add to calendar". Now "Event is over".
- `booking_manage.php`: a past booking's own link said it may have expired or been moved. Now its time has passed; it still opens nothing.
- `erp_invoice.php`: a refused link was the plain English text "Not found". Now a translated card, the same for every reason.
- `erp_quote.php` and `cart_quote.php`: a quote that ran out did not say until when it was valid or what to do.
- The refusal cards of these pages, `confirm_subscription.php` and `subscription_card.php` had no link at all.

## How does such a page lead on?
- These pages stand alone (`output_header_secure()` or a bare document): no menu, no logo. `pg_mail_link_way_on_html()` prints "Visit the site"; `pg_mail_link_shop_html()` prints "Continue Shopping" to the shop page, or the site without one.
- `includes/fn/mail_link_landing.php` is loaded by the pages themselves, not by `functions.php`. A new page behind a mail's link uses it for every state that leaves nothing to do.

## What was read clean?
- `feedback.php` (its states), `set_password.php` with a used link, `track_shipment.php`, `reserve_calendar_event.php` for an ended event, `privacy_download.php`, `support_request.php`, `short_link_gone.php` (drawn in the site's design).

## What was not looked at?
- The page a review or back-in-stock link opens after the product was disabled or deleted, the order receipt link for a guest, membership renewal links, `view_email_campaign.php`. The unsubscribe link after the address changed is issue #18405.

Test: `tests/mail_link_landing_test.php`, `tests/cart_link_note_test.php`, `tests/event_tickets_page_test.php`.

Related: docs/memory/commerce/cart-link-order-owner.md, docs/memory/commerce/event-tickets-page.md, docs/memory/commerce/booking-manage.md, docs/memory/erp/erp-invoice-public-link.md, docs/memory/erp/erp-quote-guest-link.md
