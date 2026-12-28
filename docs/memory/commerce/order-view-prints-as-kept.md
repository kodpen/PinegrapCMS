---
name: order-view-prints-as-kept
description: The designed Order View prints a placed order's amounts as the order keeps them (pg_order_money()), never in the currency the buyer picked: the order fields, conditions, Currency symbol
module: order_currency, widgets_entity_fields
---

## In which currency does the designed Order View print?
- In the one the order is kept in, always: `$fmt_money` in `_render_system_widget_order_view()` is `pg_order_money()`, the function of the buyer's printed summary. The currency the buyer picked changes nothing on a placed order. Decided for #20755: a placed order is a record.
- An order charged in another currency than the base prints what was charged; one from before `charged_currency` prints in the base and says nothing more. No converted figure and no "(charged)" beside it.
- Before: an order in the base was converted at today's rate, so last year's order read another total each month.

## Which amounts follow it?
- Lines, the price before an offer, gift cards of a line, subtotal, discount, tax, shipping, surcharge, total, installments, refunds in the timeline.
- "More order fields" and the line's tax (`pg_sw_entity_money_in_order()`): any order row with `charged_currency`, which `pg_sw_entity_order_read()` and `pg_sw_entity_order_line_event()` give it.
- "Currency code" (`__order_currency`) names the currency of those amounts, not `orders.currency_code`, which is what the buyer had picked at the checkout: "₺556,48 USD" would be wrong.
- A condition on an amount compares the kept figure, the same for every buyer. A total such as "£125.80 GBP (€142.96)" was no number to a condition (`pg_sw_cond_amount()`).
- Today's price of a line's product (extra shipping cost, reservation price) is no amount of the order: it stays in the visitor's currency.

## What does the widget's "Currency symbol" setting do?
- It is written for the base currency (`$order_symbol`, third argument of `pg_order_money()`). An order in another currency keeps its own symbol. Its placeholder shows the base symbol.

## And while the base currency is being moved?
- `pg_order_kept_in()` reads the order as the job will leave it (`pg_order_in_move()`), so an order not reached yet prints in the old base, here and on the printed summary.

## Which other widgets show placed orders?
- My Account and the order history lists print the total in the base or the order's own currency: they never converted. The thank-you page and the designed receipt e-mail are this widget.
- The classic View Order and receipt still convert an order in the base and name the charged total beside it: left as they are.

Tests: `tests/order_view_charged_total_test.php`.

Related: docs/memory/commerce/order-currency-screens.md, docs/memory/commerce/order-charged-currency.md, docs/memory/designer/widget-entity-fields-order.md
