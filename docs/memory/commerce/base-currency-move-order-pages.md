---
name: base-currency-move-order-pages
description: The pages and mails of one order while the base currency moves: which ones print an order the job has not reached yet in the old base, through which function, and what a sandbox showed
module: order_currency, returns, sms_messages
---

## In which currency does one order's page read while a move runs?
- In the currency the order was placed in, whether the job has reached it or not. An order it has not reached has no `charged_currency` yet, so a row is read through `pg_order_in_move()`, which needs `id`, `status` and `order_date` beside it.
- Symptom (2026-12-26): on a shop moving from dollars to lira, the classic View Order and receipts printed a $250.20 order as ₺250.20 until the job reached it.

## Who reads it so?
| Page or mail | Through |
|---|---|
| Classic View Order, classic receipt page, plain-text receipt, a classic page as the receipt e-mail | `pg_order_display_begin()` |
| Order view widget (page and e-mail), the buyer's printed summary | `pg_order_kept_in()` |
| Mails of a return (the refund's amount) | `pg_return_mail_context()` |
| A return's refund: View Return's card, its mail and log lines, the API | `pg_return_refund_plan()` |
| The receipt page's purchase event for Google | the row of `get_page_content.php` |
| Site API and storefront API order | `pg_order_amount_currency()` on their own row |
| The order's text messages (`^^total^^`) | the row of `pg_sms_message_order()` |

- None of them reads the order a second time for it.
- The classic pages print such an order as they print one the job has reached: with the code after the figure ($250.20 USD) and without the "(base total) *" note.

## What does a new reader of `charged_currency` do?
- Selects `id`, `status` and `order_date` with it and asks `pg_order_amount_currency()`, `pg_order_money()` or `pg_order_in_move()`; a row without them reads as the new base during a move. The order SMS was such a row until #21310: a $250.20 order was texted as ₺250.20. `^^total^^` is offered in "Order received" alone, so only an order placed just as the move opened met it.

Tests: `tests/order_pages_base_move_test.php`, `tests/order_view_charged_total_test.php`.

Related: docs/memory/commerce/base-currency-move-orders.md, docs/memory/commerce/order-currency-screens.md
