---
name: order-access-after-sale
description: What the buyer of access reads after paying (#18612): the receipt while it waits or once cancelled, the closed page's last day, My Account's Purchased Access list
module: order_access_account
---

## What does the receipt say while it waits (#18612)?
- `pg_order_access_receipt_messages($order_id)` decides for the receipt page, both halves of the receipt e-mail and My Account's order; `pg_order_access_receipt_texts()` is the pure rule. The product's own message ("Download now") is left out and one sentence stands there: not open yet, the shop has been told. The reason is only on the staff's screen.
- A cancelled order prints "This order was cancelled." in place of every product message.

## What does a page closed after the bought time say?
- A private folder's page: `pg_order_access_ended_message()`, called by `get_page.php`: the day it ended and a link to where it is bought again (`pg_order_access_last_order()`).
- That link is the last order that sold it, "See order #…, where you can buy it again", only where the order page has a reorder link: the classic page, or a designed one whose order widget places `__reorder_url`. The shipped designs do not, so there it is "Buy it again" to the page of the newest bought product still on sale; no such product, no detail page or the shop off: no link (#19396).
- A members' page: `pg_membership_page_ended_message()` (`membership-one-year-hunt.md`) with the same link after the account page's. The link (`pg_order_access_order_link_html()`) carries the class `pg-error-link`: a designed error page drops every other link (`designer/error-page-widget.md`).
- A private file says the same (`bought-access-shown.md`).

## Where does the buyer see the last day?
- My Account, "Purchased Access" (`pg_order_access_bought()`, variable `bought_access` of the page's layout): each product with "Open until", "Ended on" or "No end date". A site's own saved layout prints it only when it uses the variable; the Account widget does not yet (#18621).

Tests: `tests/order_access_account_test.php`.

Related: commerce/order-access-account.md, commerce/order-cancel-folder-access.md
