---
name: gift-cards-hunt
description: Bug hunts of the gift card screens, the card on a cart and an order, issuing and redeeming (2026-12-11 #15052, 12-18 #16177, 12-21 #17260): fixed, read clean, left
---

## What did the hunt of 2026-12-11 fix?
- A card an order issues, and its auto campaign line, wrote the whole spendable code into the Site Log; now `pg_gift_card_log_code()` (`gift-card-code-in-site-log.md`).
- The designer cart kept recipient rows of units a line no longer holds, so the order screen showed "Gift card (2 of 3)" with no card; now trimmed to the quantity (`gift-card-recipient-check.md`).

## What was left?
- #15056: a cancelled order still mails its gift card on the delivery date. The `email_campaigns` row names no card or order, so stopping it needs a link (schema) and a restore rule; `process_order_cancellation()` sits in `ecommerce.php`.

## What read clean?
- Gift Cards list (empty, active, spent, expired, store credit, top amount, longest From and Recipient) and its totals; Add and Edit Gift Card at 1440 and 390 px, light and dark, with a failed save (bad balance, bad date, blank amount, quantity 0, a 3,000-character note); Redemption History; the Store Credit card and its refused Delete.
- Applying a code (express order, order preview) and its refresh at submit (deleted, expired, spent, someone else's credit, a repeat); `remove_gift_card_from_order.php`; the custom layouts' remaining balance (major units on both sides).
- The legacy cart and the express order rewrite a line's recipients for its quantity; the quick edit's access matches the screen's.

## What did the hunt of 2026-12-18 (#16177) fix?
- The API's create, update and delete Site Log lines printed the whole code; now `pg_gift_card_log_code()` (`gift-card-code-in-site-log.md`).
- A market order issued its gift cards with the foreign line price as base units (`gift-card-issued-value.md`).
- The card e-mail's "View this email at our site" link was English in every language.
- A deleted card's unsent e-mail still went out (`order-cancel-gift-card-email.md`).

## What read clean on 2026-12-18?
- `includes/fn/gift_card_list_edit.php` (quick edit guards, change check, cells), `includes/fn/gift_card_recipients.php` and its callers (order preview, `cart_action.php`, the express order's quantity change).
- `pg_order_complete_gift_cards()` partial use and concurrent spend, `pg_gift_card_applied_discount()`, the checkout list's per-card split, the express order's apply and recipient checks, Add Gift Card, the API list search.

## What did the hunt of 2026-12-21 (#17260) fix?
- Edit Gift Card saved the expiry and notes it opened with over those a cancelled order wrote meanwhile: the card was spendable again (`gift-card-balance-edit.md`).
- View Order and Print Order printed a card's applied amount, in the order's currency, with the base symbol (`market-gift-card-credit.md`).

## What read clean on 2026-12-21?
- Applying a code (order preview, express order), the submit refresh, `pg_order_complete_gift_cards()` and the card e-mail's fields, the cancel's expiry and restore, store credit for a cancelled order, a return's refund split, the checkout list split, the API's update and delete, the Gift Cards list export.
