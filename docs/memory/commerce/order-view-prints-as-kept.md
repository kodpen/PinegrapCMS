---
name: order-view-prints-as-kept
description: The designed Order View prints a placed order's amounts as the order keeps them (pg_order_money()), never in the currency the buyer picked: the order fields, conditions, Currency symbol
module: order_currency, widgets_entity_fields
---

## In which currency does the designed Order View print?
- In the one the order is kept in, always: `$fmt_money` in `_render_system_widget_order_view()` is `pg_order_money()`, the function of the buyer's printed summary. The currency the buyer picked changes nothing on a placed order (#20755).
- An order charged in another currency than the base prints what was charged; an order from before `charged_currency` prints as kept and says nothing more.
- Before: an order in the base currency was converted at today's rate, so last year's order read another total each month.
