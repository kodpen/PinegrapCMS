---
name: order-rest-goods-back
description: An order whose every line was given back asks for its unpaid rest (gift_card_short) no more: the one rule in PHP and SQL, who asks it, who reads the raw column, the revenue, and what is left
module: order_return_paid, ecommerce, cash_on_delivery
---

## Does an order still ask for its unpaid rest once the goods are back?
- No (architect, 2026-12-28, #22457): neither an exchange's difference nor what a gift card left short. Before, a buyer who gave an exchange order's goods back still read "Still to pay: 12.00", View Order "Awaiting 12.00 (exchange difference)", and revenue counted the 12.00.
- `pg_order_short_asked($order)` and `pg_order_short_asked_sql($table)` say what is asked for: 0 once every active line's units were given back (`pg_order_line_given_back_sql()`: returns refunded or exchanged, and refunds of lines). Both read `pg_order_goods_back_sql()`; `tests/order_short_asked_test.php` holds them together.
- Of an exchange they are lower by what the buyer already paid on its invoice (`erp/erp-exchange-receipt-follows.md`); `pg_order_short_waited()` is the goods rule alone.
- The lines are read for an order with a rest above 0 alone. A row without its `id` is taken as not given back: a new reader selects `id`.

## Why is the column not set to 0?
- 0 says "paid": `pg_order_money_asked()` would count the 12.00 as money that came in and let it be refunded (tried on a sandbox). The column and that function stay as they are.

## Who asks the rule?
- `pg_order_gift_card_short_waits()` and its SQL, and through them the orders list's mark and filters, View Order's pill and Payment Received, the order print, the buyer's status, the API's `awaiting_payment`, bulk payments and the daily digest.
- `pg_order_gift_card_short_paid()` refuses to record it. `POST /orders/{id}/payment` with `part` `gift_card_short` answers `not_awaiting_payment`, never "unchanged", which would say it had been recorded.
- `pg_order_cod_remainder()`, the buyer's line on the return (`pg_return_exchange_shown()`: "Exchanged." with nothing about money), the return's Exchange card, the ERP's reminders of overdue documents (`erp_overdue_unpaid_documents()`).

## Who reads the raw column?
- Whoever asks whether the money came in: `pg_order_gift_card_short_none_sql()` (picking, access, reviews), the automatic invoice, `pg_return_payment_state()`, the order page's "Payment Received" step, for an exchange too (`order-exchange-rest-told.md`), `pg_order_money_asked()`.

## What does revenue count?
- `pg_order_revenue()` and its SQL take the rest off an exchange order's total once its goods are back (`pg_order_short_waited()`). A gift card's rest stands beside the total, so nothing is taken off there.
- The Order Report's and the sales API's other columns do not hold it: for such an order they add up to the rest more than its Total.

- The orders list names an exchange's rest "exchange difference", in the pill and in the search; it said "gift cards" while its rows lacked `follows_kind`.
- The ERP's account balance never reads the rest (tried with the ERP on: it holds the documents alone).

## What is left?
- A part of the lines back: the whole rest is still asked for. A share would need its own amount on the order.
- Such an exchange order reads "Partially refunded": `pg_order_refund_state()` compares with the total, which holds the rest.

Related: docs/memory/commerce/order-exchange-press.md, docs/memory/commerce/gift-card-short-awaiting-payment.md, docs/memory/commerce/order-exchange-revenue.md
