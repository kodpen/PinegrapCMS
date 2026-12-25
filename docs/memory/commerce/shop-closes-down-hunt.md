---
name: shop-closes-down-hunt
description: Bug hunt of a shop that closes for good (2026-12-25): what goes on after Commerce is switched off and where the switch says so, the card data sweep; what read clean, what was left
module: shop_switch
---

## What does the Commerce switch say of what goes on without the shop?
- Site Settings › Ecommerce, under "Enable Commerce": "2 subscriptions go on being charged. 1 return is still open. 1 marketplace goes on selling." Nothing when none of them is there.
- On: help text, each count a link to its screen, and that Subscriptions and Returns do not open with the shop off. Off: in amber; only Marketplaces is a link, as the other two refuse.
- `pg_shop_switch_goes_on()` counts: subscriptions active and past due (what the renewal charges), returns in `pg_return_open_statuses()`, marketplace accounts that are active. `pg_shop_switch_goes_on_sentence()` writes it.
- Before (PR #20615) the switch said only that nothing can be bought, while the renewal job went on charging cards.

## What else was fixed?
- The hourly sweep of card data of processed orders stopped with the shop off, so the last orders kept theirs. It runs whether the shop is on or not (`card-data-manual-processing.md`).
- An auto dialog for "Visitors with a cart" opened for a visitor whose session still held an order, over a cart page that draws nothing. With the shop off nobody has a cart (`pg_auto_dialog_session_has_cart()`).

## What read clean?
- Every product off sale, Commerce on (sandbox, 79 pages as a visitor): order forms offer nothing, a product's address and the search give nothing. A cart filled before was not tried here (`cart-product-changes-hunt.md`).
- In the code: the cart recovery mail and "time to reorder" ask for a product on sale; back in stock, access ending and expiring credit notices wait with the shop off; Sales watch is silent; supplier feeds do not run; ERP jobs do nothing with the ERP off.
- Shop off: the classic View Order page still shows an old order; Orders, one order, Gift Cards with their open balance and the reports open for staff by address.
- Shop off: a customer who asks to be erased is: the account goes, their subscriptions end without a charge, the order keeps its number and total without the name (sandbox).
- The site's structured data holds no opening hours, so nothing goes on saying "open".

## What was left?
- What is still owed (subscriptions, returns, refund reminders, parcel tracking, the customer's old orders) could not be done with Commerce off; since #20623 it stays open while the shop holds some (`shop-off-what-is-owed.md`).
- A product a supplier feed closed itself (stock 0) is put back on sale when the feed has stock again, also when staff meant every product to stay off: its feed is to be paused before the closing.
- Not there, so no fault: a "stop selling" state beside the switch, ending many subscriptions at once, paying a gift card's balance out in money.
- Not tried: a real card charge or payment service, a marketplace account, a carrier, the Workspace's flows and assistants, scheduled posts, booking, chat, the closing of tills and the accountant's yearly look in the ERP.

Tests: `tests/shop_closes_down_test.php`.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/commerce/product-off-sale-goes-on.md, docs/memory/ui/settings-ecommerce.md, docs/memory/ui/site-features-off-hunt.md
