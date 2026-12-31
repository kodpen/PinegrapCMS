---
name: order-returns-set-kept-paid-units
description: A later return's refund counts the kept units it paid for, whatever "Goods in Stock" says of their arrival afterwards; what is said when a unit that came was never paid for
module: returns_kept_later
---

## Which units does the refund of a later return count?
- Those it paid for, not those that arrived. Counted by arrival, a unit refunded and then said not to have arrived was paid for a second time when it came in another return (#23903).
- How many units can still come back is another question and follows the arrival alone (`open` of `pg_return_later_states()`).

Related: [[order-returns-set-kept-part-later]], [[order-returns-set-kept-amount]], [[order-returns-in-parts-hunt]]
