---
name: shipping-method-no-days-no-estimate
description: Which estimated ship and delivery date an order gets from a shipping method with neither handling nor transit time: none, not shown and not stored; a requested arrival date stays
module: order_completion, shipping
---

## Which estimate does a shipping method that knows no days give?
- None. With Handling Time and Base Transit Time both empty the buyer is shown no estimated ship or delivery date, and `ship_tos.ship_date` and `delivery_date` stay empty (`0000-00-00`).
- Why: empty was counted as 0 days, so an order read "Estimated delivery: today" though the shop had never said a time.
- Architect (2026-12-24): `workflow/decisions-made-product-325.md`.

## What of a buyer who chose a Requested Arrival Date?
- The order keeps it as its delivery date; the ship date is counted back from it (`order-ship-date-shipping-day.md`).

## Who writes the two dates of a new order?
- `pg_order_complete_ship_dates()` (`includes/fn/order_completion.php`) alone, for every checkout and for subscription renewals.

Related: docs/memory/commerce/order-ship-date-shipping-day.md, docs/memory/commerce/order-shipped-from-facts.md
