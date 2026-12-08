---
name: bug-hunt-areas-my-account-system
description: Bug hunt of the built-in My Account screen (my_account_system.php, get_my_account.php), 2026-12-08: cancelled orders listed, a deleted start page's empty link; what read clean, what was left
---

## Which area was hunted?
- The built-in My Account screen a page of type my account draws with no designed layout (slug `my-account-system` on a new site): `includes/templates/my_account_system.php` and the rows `get_my_account.php` gives it.
- Read with it: the handlers it links to (`order_history_reorder.php`, `order_history_retrieve_order.php`, `order_history_delete_order.php`, `remove_recipient.php`) as the earlier hunt `bug-hunt-areas-customer-accounts-addresses.md` left them. Store credit, privacy request and commissions are their own hunts (`bug-hunt-areas-store-credit-account.md`, `bug-hunt-areas-privacy-requests.md`, `bug-hunt-areas-affiliates-points.md`).
- Saved cards, subscriptions, forms and passkeys are parts of the designer my_account widget only; this screen has none of them.

## What did it fix? (tests/my_account_system_hunt_test.php)
- Cancelled orders: `get_my_account()` read them (`status = 'cancelled'`) but the screen never printed them, so an account whose only order was cancelled had no Order History at all. The screen now lists them under "Cancelled Orders" (number, date, total, View; no Reorder), as the designer widget's `account.orders` already shows them with a Cancelled badge.
- A start page that was deleted: `get_page_name()` gave `''` and the screen showed "My Start Page" with an empty link to the home page. The row is now left out, as the folder view already did.

## What read clean?
- Every list reads the signed-in account's rows only (`orders.user_id`, `address_book.user`, the contact by `USER_CONTACT_ID`); a signed-out visitor gets `''` before any query.
- An account with no contact, no orders and no recipients draws the account, e-mail and an empty profile block, without warnings.
- Values are escaped with `h()`; the two confirm texts run `escape_javascript()` before `h()`, so a quote or backslash in a ship-to name cannot end the script. Raw prints are HTML built by the code: messages, the Google notice, `prepare_amount()`/`pg_format_money()` totals, the form token.
- Reorder, retrieve, delete and remove links carry the session token, and their handlers check the owner.

## What was left as it is?
- The classic `includes/templates/my_account.php` lists no cancelled orders either. Its condition text `$complete_orders or $incomplete_orders` is what the layout converter (`layout_convert.php`, `has_orders`) matches, so a change there belongs to a step that changes the converter too.
- A recipient without a city prints a lone comma before the state; cosmetic.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-customer-accounts-addresses.md, docs/memory/designer/widget-lists-order.md
