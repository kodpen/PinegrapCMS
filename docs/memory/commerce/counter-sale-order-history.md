---
name: counter-sale-order-history
description: My Account's Order History lists an account's site orders and the counter sales made to its contact, not the sales a cashier rang up; who a channel takes as the customer of a counter sale
module: widgets_account
---

## Whose Order History does a counter sale stand in?
- The buyer's: the designed My Account (`_pg_my_account_extras()`) and the classic page (`get_my_account.php`) list by `pg_order_rights_orders_sql()`, never by `orders.user_id`, which on a counter sale (`orders.type = 'local'`) is the cashier (#19163).
- Before, a cashier who also buys from the site read the day's sales as their own orders, and the list of 50 pushed their real ones out; the buyer did not see the sale.

Related: docs/memory/commerce/order-access-contact.md, docs/memory/core/staff-who-is-customer-hunt.md, docs/memory/commerce/counter-sale-overview.md
