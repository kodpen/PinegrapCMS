---
name: order-access-after-sale
description: What the buyer of access reads after paying (#18612): the receipt while it waits or once cancelled, the closed page's last day, My Account's Purchased Access list
module: order_access_account
---

## What does the receipt say while it waits (#18612)?
- `pg_order_access_receipt_messages($order_id)` decides for the receipt page, both halves of the receipt e-mail and My Account's order; `pg_order_access_receipt_texts()` is the pure rule. The product's own message ("Download now") is left out and one sentence stands there: not open yet, the shop has been told. The reason is only on the staff's screen.
- The designed order page and its e-mail (Order View widget) print the messages too: `pg_order_view_told_messages()`; none on a cancelled order (#20587).
- A product that sold access and has no unit left after its refunds prints "The access you bought was refunded." (`pg_order_access_refunded_products()`, #22977). Before, a course refunded from an order of two still said "Start here". Goods without access keep their message.
- A cancelled order prints "This order was cancelled." in place of every product message.
- Once the bought time has ended: "Your access to what you bought ended on …" (`pg_order_access_ended_folders()`). The receipt e-mail is made before the order gives its access, so a last day before the order's own date is an earlier purchase's and is not named.
- Access that closed with its subscription or recurring profile keeps no day: "Your access to what you bought has ended." (`pg_order_access_over_folders()`).
- Two products with the same receipt message (the editions of one program) print it once.

## What does a page closed after the bought time say?
- A private folder's page: `pg_order_access_ended_message()`, the day it ended and a link to where it is bought again (`pg_order_access_last_order()`); ordered again already, it says when that opens and has no link ([[order-access-sale]]).
- That link is the last order that sold it, "See order #…, where you can buy it again", only where the order page has a reorder link: the classic page, or a designed one whose order widget places `__reorder_url`. The shipped designs do not, so there it is "Buy it again" to the page of the newest bought product still on sale; no such product, no detail page or the shop off: no link (#19396).
- A members' page: `pg_membership_page_ended_message()` (`membership-one-year-hunt.md`) with the same link after the account page's. The link (`pg_order_access_order_link_html()`) carries the class `pg-error-link`: a designed error page drops every other link (`designer/error-page-widget.md`).
- Membership days ended, ordered again and not paid: "You have ordered this already, and it is not open yet." in place of the link, on a members' page, its file and My Account's note (`pg_membership_again()`).
- A private file says the same (`bought-access-shown.md`).

## Where does the buyer see the last day?
- My Account, "Purchased Access" (`pg_order_access_bought()`, variable `bought_access` of the page's layout): each product with "Open until", "Ended on" or "No end date".
- The day is the last one the account opens the folder, a longer right on a folder above counted (`pg_order_access_open_until()`). A line refunded in full is not listed, though another purchase keeps the folder open (#22977). The starter site's layout (`layouts/971.php`) prints it too; a site's own saved layout only when it uses the variable. The Account widget prints it by itself (`pg_acct_place_bought_access()`, #18621).

Tests: `tests/order_access_account_test.php`.

Related: commerce/order-access-account.md, commerce/order-cancel-folder-access.md
