---
name: typed-price-one-reading
description: Every box a shop price is typed in reads it through pg_amount_typed_figure() and refuses a third decimal (0.085, 1.085 on a point site): the doors, the refusal, files, /price, what is no price
module: order_currency, ecommerce
---

## How is 0.085 or 1.085 read where a price is typed?
- By one function, `pg_amount_typed_figure()`: one mark with three digits behind it is the decimal mark when it is the site's, or when the whole part is 0 or longer than three digits; else it groups thousands.
