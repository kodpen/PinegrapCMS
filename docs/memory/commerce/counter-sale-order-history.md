---
name: counter-sale-order-history
description: My Account's Order History lists an account's site orders and the counter sales made to its contact, not the sales a cashier rang up; who a channel takes as the customer of a counter sale
module: widgets_account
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

## Who may print the order summary?
- `order_invoice_print.php`: the account the same function names, or an administrator.

Related: docs/memory/commerce/order-access-contact.md, docs/memory/core/staff-who-is-customer-hunt.md, docs/memory/commerce/counter-sale-overview.md
