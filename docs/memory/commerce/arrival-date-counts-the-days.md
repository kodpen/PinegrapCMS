---
name: arrival-date-counts-the-days
description: An order wanted for a later day (Requested Arrival Date) is counted from that day, not from its own date, by the pick waves, "still to come" and a shelf count; the question asked first, its speed
module: preorder, pick_waves, units_to_send, stock_count_held
---

## From which day do the 90 days of an order with a requested arrival date count?
- From that day (`ship_tos.arrival_date`), address by address, on orders up to 365 days old: the rule of a pre-order, read from the same function (`pg_preorder_line_recent_sql()`).
- Symptom before (#24200): plants in stock, ordered in January for the middle of April, left the pick waves, "still to come" and a shelf count's held units 90 days after the order; counted then, sold goods went on sale again.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/units-to-send.md, docs/memory/commerce/preorder-out-question-speed.md
