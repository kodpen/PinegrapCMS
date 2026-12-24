---
name: three-decimal-currencies
description: The seven currencies counted in thousandths (BHD, IQD, JOD, KWD, LYD, OMR, TND) keep amounts to two decimals, print three (1.250) and refuse a typed third decimal other than 0
module: order_currency
---

## How is 1.255 kept in a shop in Kuwait?
- It is not kept: every amount is stored in hundredths, for every currency, and the open version adds no other unit. "1.250" is taken, "1.255" is refused with a sentence that names the limit. It is never rounded.
- Architect (2026-12-24): the limit stays, is told where a currency is chosen, and never bites silently.
