---
name: counter-sale-whole-units
description: Create Order, the counter sale and POST /orders in a shop whose currency has no decimals (JPY, KRW, CLP, ISK, VND): prices, tax, total and payment parts in whole units (#19751)
module: local_order
---

## Which smallest unit does a counter sale count in?
- The one of the store's base currency, the currency every counter sale is in (`counter-sale-base-currency.md`).

Related: docs/memory/commerce/market-currency-whole-units.md, docs/memory/commerce/counter-sale-overview.md
