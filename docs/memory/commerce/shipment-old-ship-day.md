---
name: shipment-old-ship-day
description: The ship day the update gives an old parcel (shipping_tracking_numbers.shipped_at) is counted in the site's time zone, not the server's; why View Order offered to fix right shipment dates
module: shipping
---

## Which moment does the update write for an old parcel?
- Noon of `ship_tos.ship_date` in the site's zone (`config.timezone`, the server's when empty or unknown to PHP), at most now: the moment `pg_shipment_day_time()` writes for a day. `upgrade_2026_11_0_shipped_days()` in `includes/migrations/2026.11.0.php`, called by `upgrade_2026_11_0_shipments()`.
- One UPDATE for all rows. The day is counted from the date alone (`TO_DAYS()`), so neither MySQL's session zone nor PHP's default zone matters. An hour of daylight saving time leaves noon on its day.

## What went wrong before?
- The update screen runs without `init.php`, so in the server's zone. `UNIX_TIMESTAMP(ship_date)` gave the server's midnight: on a site west of its server that is the evening of the day before.
- Seen on a site in US Central on a server in UTC, updated from 2026.4.10: all 161 old parcels read a day early. View Order of an invoiced order said its ship date differs from the invoice's and offered "Fix the shipment date", which would have written the wrong day into the invoice.

## What about a site that ran an earlier build of the version?
- The step also mends a row that holds exactly the server's midnight of its ship date and that no save has touched (`created_at` 0). Such a site has to run the upgrade steps again (`release/rerun-upgrade-steps.md`).

## What must another step keep to?
- A step that turns a date into a unix time never relies on `UNIX_TIMESTAMP(<date>)` or PHP's default zone alone.
- Test: `tests/old_parcel_ship_day_test.php`.

Related: docs/memory/commerce/shipment-row-schema.md, docs/memory/data/site-other-time-zone-hunt.md
