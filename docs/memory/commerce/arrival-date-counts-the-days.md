---
name: arrival-date-counts-the-days
description: An order wanted for a later day (Requested Arrival Date) is counted from that day, not from its own date, by the pick waves, "still to come" and a shelf count; the question asked first, its speed
module: preorder, pick_waves, units_to_send, stock_count_held
---

## From which day do the 90 days of an order with a requested arrival date count?
- Architect (2027-01-01): from that day, address by address, on orders up to 365 days old (`PG_PREORDER_ORDER_DAYS`): the rule of a pre-order, read from the same function (`pg_preorder_line_recent_sql()`). With both, the later day decides.
- Symptom before (#24200): 40 yews in stock, ordered in January for the middle of April, left the pick waves, "still to come" and a shelf count's held units 90 days after the order; counted then, the 40 went on sale again.
- An address of the same order that asked for no day keeps the order's own 90 days.

## Which day is read?
- `ship_tos.arrival_date`: the day the buyer typed, or the day of the shop's own choice (a fixed date), copied at the checkout. "At Once" has no day and is stored as `0000-00-00`; such an address asked for none. The condition is `pg_arrival_day_recent_sql()` alone, by the day in the site's time zone.
- The choice's row (`arrival_dates`) is not asked: it may be changed or deleted since, and the day on the address stays.

## Who follows it?
- Pick waves and Pack, the units still to send (`pg_orders_units_to_send()`: shipping e-mail, delivery notes, returns, a cancel's stock), a shelf count's and Pack's held units, goods that come in and Stock Planning's owed units, the delivery note list, the pickup orders waiting at a location.
- Not: the wait for the money of a cash on delivery order (a payment rule, from the order), the automatic label (made at the payment), the dashboard's waiting time.
- "To ship" of All Orders, its menu count and the Shipping pill have no limit of days; the order stood there all along (tried, 2027-01-01).

## What does it cost a shop with a million orders?
- The lists over all orders (the waves, a location's pickups) first ask whether an older order has such a day (`pg_arrival_day_lately()`, one answer a request), and only then look through 365 days. A reader that names its products, orders or addresses does not ask: the address is looked up by its id.
- 1.00 M orders in three years, medians in ms, MariaDB 10.11 / MySQL 8.0, 128 MB buffer pool. `ship_tos.arrival_date` has no index; "with" is a trial of one:

| Addresses with a day | The question | with an index | All waiting addresses, before | now | with an index |
|---|---|---|---|---|---|
| none | 423 / 320 | 0.1 / 0.2 | 5,001 / 5,831 | 5,292 / 6,025 | 5,097 / 5,828 |
| 1 in 20 | 283 / 239 | 0.2 / 2.1 | 4,774 / – | 6,542 / 6,795 | 5,903 / 6,855 |
| 19 in 20 | 306 / 236 | 0.2 / 21 | 5,116 / – | 7,316 / 8,044 | 6,987 / 7,735 |

- The wider window costs about 2 s on that read when nearly every address has a day.
- The held units of one product: unchanged (5 ms; 1.3 s for a product with 122,000 lines). Asking first there took one from 4 to 465 ms, so those readers do not ask.

## Why has `ship_tos.arrival_date` no index?
- Measured and not added (2027-01-01, #24210): it saves the question alone, 0.2 to 0.4 s of a read of 5 to 8 s at a million orders; the wider window costs the same with it. Not to be proposed again on these figures.

Tests: `tests/arrival_date_waiting_test.php`.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/units-to-send.md, docs/memory/commerce/preorder-out-question-speed.md
