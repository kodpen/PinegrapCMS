---
name: counter-sale-order-history
description: A counter sale belongs to its buyer - My Account's Order History, the order's page, summary and files, and the customer a Workspace channel names; a till's open cart is no saved cart
module: widgets_account, widgets, product_form_uploads, order_access_account
---

## Whose Order History does a counter sale stand in?
- The buyer's: the designed My Account (`_pg_my_account_extras()`) and the classic page (`get_my_account.php`) list by `pg_order_rights_orders_sql()`, never by `orders.user_id`, which on a counter sale (`orders.type = 'local'`) is the cashier (#19163).
- Before, a cashier who also buys from the site read the day's sales as their own orders, and the list of 50 pushed their real ones out; the buyer did not see the sale.
- A sale to a contact without an account stands in no list, and in the account's from the day one is linked to that contact. A second contact with the same e-mail address is another contact: its sales are not in the first one's list.
- A cancelled sale stays in the designed list with its badge.

## Can a sale still open on the till be a saved cart?
- No: the classic page's saved carts read `orders.user_id` and leave out `type = 'local'`. `pg_order_rights_orders_sql()` must not be used there: until the sale is completed the till's cart carries the cashier's own `contact_id`, and it would come back as the cashier's.

## Who is the customer of a counter sale in a Workspace channel?
- `ws_watch_order_customer()`: the order's contact and that contact's account (`pg_order_rights_user_id()`); neither for a walk-in sale, no account for a contact without one.

## Whose are the order's page, summary and files?
- The buyer's, as the list: the Order View widget, the classic view order page, `order_invoice_print.php` and the files of the product form answers (`pg_pfu_file_lines()`) take the account from `pg_order_rights_user_id()`. A new page of an order does the same.
- `get_file.php` has no `pg_schema_has()`, so `pg_pfu_file_lines()` looks for `orders.type` itself and gives the function whole rows.
- The page needs nothing of its own for a counter sale: without a recipient no shipping card is drawn.

## What else does a buyer find of a counter sale?
- My Account's "Purchased Access" lists what the sale opened, "Buy it again" names it as the newest order that sold the access, and the receipt says the last day once it has ended (`order_access_account.php`, #19744).
- The order's e-mails carry "View your order" when the contact has an account (`order-mail-button-account.md`). A walk-in sale and a contact without an account have no button.
- Two contacts with one e-mail address are two buyers: an account finds its own contact's sales, never the other's.
- Before, these four asked `orders.user_id`: a buyer who bought only at the counter had an empty list and no link.
- `pg_order_access_last_order()` loads `order_completion.php` itself, as a file request (`get_file.php`) does not have it.

Tests: `tests/counter_sale_order_history_test.php`, `tests/counter_sale_buyer_access_test.php`.

Related: docs/memory/commerce/order-access-contact.md, docs/memory/core/staff-who-is-customer-hunt.md, docs/memory/commerce/counter-sale-overview.md
