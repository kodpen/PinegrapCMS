---
name: customer-value-return-invoices
description: What comes off an order's worth in the Customers Report, Total spent, Mailchimp, cart recovery and Net Total on View Order: refunds, or goods credited on return invoices, whichever is more
module: customer_values, order_page_facts
---

## What comes off an order's worth?
- `pg_customer_value_order_back_sql()` (`includes/fn/customer_values.php`): the money refunded (`orders.refunded_amount`) or what the order's ERP return invoices credit (cancelled ones left out), whichever is more; of a paid order both name the same goods, so they are never added.
- Every reader selects it as `refunded_amount`, so the pure rules (`pg_customer_value_order_counts()`, `pg_customer_value_order_amount()`) stayed as they were: the Customers Report, the customer rhythm, Lead sources revenue, recovered carts; in SQL "Total spent" of the contact group rule, the assistant's customer search and Mailchimp.
- An order credited in full counts for nobody, as one refunded in full does.

## Why?
- Goods given back on an order nobody has paid yet (on the customer's account, cash on delivery) return no money: `refunded_amount` stays 0 and the return invoice is the credit (`order-return-on-account.md`). An office that gave its bottle deposits back every month was worth more than it paid, while its balance and the profit were right (PR #22668).

## And an exchange?
- Its return invoice credits the first order, but the part that paid the exchange order (`return_paid`) is not taken off: the exchange counts without it (`pg_order_revenue()`), so the money would be gone from both.

## What is Net Total on an order?
- The total less the same amount, on View Order, its print and My Account's order page: `pg_order_net_of()` (`includes/fn/order_page_facts.php`) reads it from `pg_customer_value_order_back()`, the SQL rule for one order.
- What the return invoices credit beyond the refund has a line of its own, "Credited on return invoices", so Total less Total Refunded less that line is Net Total. "Total Refunded" stays the money alone. The line stands without a refund too, and names no invoice: whoever may open the order reads it, with or without the right to the ERP.
- With no return invoice, or where the refund names the same goods, the lines are as they were.
- The amounts are in the order's currency without a conversion: its invoice is in that currency and a return copies it (`erp/erp-order-invoice-currency.md`).
- The symptom (#23071): an order of 919.82 with 605.54 credited and 85.72 of it refunded said Net Total 834.10, while the invoice, the account and the Customers Report said 314.28.

## What still says money alone?
- "Refunded" under the Orders list and in the Order Report (`pg_customer_value_order_refunded_sql()`), left so on purpose: they sum the money given back. Also product sales (`pg_product_insights_counted_sql()`) and the `refunded_amount` of the API and of the designed order page, which print no net total.

## Tests?
- `tests/customer_values_return_invoice_test.php`, `tests/order_net_total_test.php`.
