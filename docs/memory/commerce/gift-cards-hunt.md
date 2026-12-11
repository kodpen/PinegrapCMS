---
name: gift-cards-hunt
description: Bug hunt of the gift card screens and the gift card on a cart and an order (2026-12-11, #15052): what was fixed, what read clean, what was left
---

## What did the hunt of 2026-12-11 fix?
- A card an order issues, and its auto campaign line, wrote the whole spendable code into the Site Log; now `pg_gift_card_log_code()` (`gift-card-code-in-site-log.md`).
- The designer cart kept recipient rows of units a line no longer holds, so the order screen showed "Gift card (2 of 3)" with no card; now trimmed to the quantity (`gift-card-recipient-check.md`).

## What was left?
- #15056: a cancelled order still mails its gift card on the delivery date. The `email_campaigns` row names no card or order, so stopping it needs a link (schema) and a restore rule; `process_order_cancellation()` sits in `ecommerce.php`.
- The API's gift card log lines still print the whole code (`includes/api/resources/gift_cards.php`, out of a gift card hunt's bounds).

## What read clean?
- Gift Cards list (empty, active, spent, expired, store credit, top amount, longest From and Recipient) and its totals; Add and Edit Gift Card at 1440 and 390 px, light and dark, with a failed save (bad balance, bad date, blank amount, quantity 0, a 3,000-character note); Redemption History; the Store Credit card and its refused Delete.
- Applying a code (express order, order preview) and its refresh at submit (deleted, expired, spent, someone else's credit, a repeat); `remove_gift_card_from_order.php`; the custom layouts' remaining balance (major units on both sides).
- The legacy cart and the express order rewrite a line's recipients for its quantity; the quick edit's access matches the screen's.
