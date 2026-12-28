---
name: customer-value-return-invoices
description: What comes off a customer's order in the Customers Report, Total spent, Mailchimp, the rhythm, Lead sources and cart recovery: refunds, or goods credited on a return invoice of an unpaid order
module: customer_values
---

## What comes off an order's worth?
- `pg_customer_value_order_back_sql()` (`includes/fn/customer_values.php`): the money refunded (`orders.refunded_amount`) or what the order's ERP return invoices credit (cancelled ones left out), whichever is more; of a paid order both name the same goods, so they are never added.
- Every reader selects it as `refunded_amount`, so the pure rules (`pg_customer_value_order_counts()`, `pg_customer_value_order_amount()`) stayed as they were: the Customers Report, the customer rhythm, Lead sources revenue, recovered carts; in SQL "Total spent" of the contact group rule, the assistant's customer search and Mailchimp.
- An order credited in full counts for nobody, as one refunded in full does.

## Why?
- Goods given back on an order nobody has paid yet (on the customer's account, cash on delivery) return no money: `refunded_amount` stays 0 and the return invoice is the credit (`order-return-on-account.md`). An office that gave its bottle deposits back every month was worth more than it paid, while its balance and the profit were right (PR #22668).

## And an exchange?
- Its return invoice credits the first order, but the part that paid the exchange order (`return_paid`) is not taken off: the exchange counts without it (`pg_order_revenue()`), so the money would be gone from both.

## What still says money alone?
- "Refunded" under the Orders list and in the Order Report (`pg_customer_value_order_refunded_sql()`), Net Total on View Order and the customer's order page, product sales (`pg_product_insights_counted_sql()`).

## Tests?
- `tests/customer_values_return_invoice_test.php`.
