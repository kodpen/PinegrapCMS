---
name: counter-sale-whole-units
description: Create Order, the counter sale and POST /orders in a shop whose currency has no decimals (JPY, KRW, CLP, ISK, VND): prices, tax, total and payment parts in whole units (#19751)
module: local_order
---

## Which smallest unit does a counter sale count in?
- The one of the store's base currency, the currency every counter sale is in (`counter-sale-base-currency.md`): `pg_local_order_step()` (`includes/fn/local_order.php`) is 100 stored hundredths in a yen shop, 1 in any other, whose figures do not change.

## What is rounded, and where?
- The price of one: `local_sale_line_price()`, so `order_items.price` is written whole. A product typed as 19.99 costs ¥20, as in the site's cart; an agreed discount is taken first and rounded once; an offer's price and a donation's amount are rounded too. An agreed price that rounds to the list price is not marked as agreed.
- The tax: `pg_local_order_lines()` hands the step to `pg_tax_by_rate()`, which rounds each rate's tax and shares it out in whole units.
- The price with tax, the struck-out list price and the product search: `pg_local_order_unit_gross()`.
- The ERP invoice, the order screen, the printed order and the till read the stored figures, so they agree to the unit.

## What about an amount typed with a fraction?
- Create Order hands the step to its script (`cfg.step`): Received and the split parts are read as whole amounts, and the box shows the whole amount once it is left.
- The server rounds the same amounts, which `POST /orders` can send with a fraction (3257 there is 32.57 yen, so 33). Nothing is refused for its fraction: two split parts that make up the total and round past it are held to it (`local_sale_split_parts()`).
- Architect (2026-12-24): an order counts in the step of the currency it is charged in, and the unit price rounds first, so price times quantity is the line. The API rounds and answers with the stored value; nothing is refused that was taken before.

## What went wrong before?
- 1,999 yen at 10% and 980 at 8% were stored with a tax of 278.30 and a total of 3,257.30, which no yen payment can meet; the site's cart gives 278.

## Are stored orders rewritten?
- No. An open counter cart is priced again each time it is read.

Test: `tests/local_order_currency_step_test.php`. Related: docs/memory/commerce/market-currency-whole-units.md, docs/memory/commerce/counter-sale-overview.md
