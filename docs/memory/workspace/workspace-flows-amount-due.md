---
name: workspace-flows-amount-due
description: The amount still due of an order in flows - amount_due of Read a record and Find records, {{amount_due}} in texts - which function gives it and why a payment reminder never names the total
module: cash_on_delivery
---

## What names the sum a buyer still has to pay?
- In a condition or a value: `amount_due` ("Amount still due") of an order, beside `total`, in Read a record, Find records (its conditions, its list, its sum) and the quick setup's "Only when". In whole units, marked as money.
- In a text: `{{amount_due}}`, written with the order's own currency and its decimals, filled as the box runs, so after a wait it is the sum of that day.
- An assistant that drafts a flow is told to ask for a payment by it (`ws_flow_ai_catalogue_hints()`).
- `total` and `{{amount}}` stay the total. No existing flow changes.

## Which function?
- `pg_order_amount_due($order)` (`cash_on_delivery.php`): 0 unless the order waits for its payment (`pg_order_awaiting_payment()`), else `pg_order_cod_remainder()`, which reads what an exchange left through `pg_order_short_asked()`. Never add up a second sum.
- `pg_order_amount_due_sql()` is the same over the query's orders row. `test_find_records_reads_the_amount_still_due` holds the two together over the same orders.
- `payment.amount_due` of the storefront's order reads it too.

## What does it come to?
- An exchange order: the difference alone. An unpaid one: its total, less what came in and what went back on a return invoice. Paid, cancelled, not placed or free: 0.
- A transfer that came in part and was partly refunded: 0, as on View Order.

## Why?
- An exchange order's total was paid in part by the return: a reminder with the total asked the buyer for the whole price again.
- Architect (2026-12-28): the field is added beside the total; the "order received" message keeps the total; a shipped flow that asks for payment by the total moves to it. None did.

Tests: `tests/workspace_flow_records_find_test.php`, `tests/api_storefront_account_test.php`. Related: docs/memory/commerce/order-exchange-rest-told.md, docs/memory/workspace/workspace-flows-record-get-box.md
