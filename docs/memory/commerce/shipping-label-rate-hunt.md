---
name: shipping-label-rate-hunt
description: Bug hunt of the checkout live rate of label-linked shipping methods and the container packing behind real-time rates: what was fixed, what read clean, what was left
module: shipping_label_rates
---

## What was fixed?
- The Real-Time Rate switch of a method linked to a carrier service that gives no price (Basit Kargo, Aras, Kargonomi: no `rate()`). The screen, the list's quick edit and the API let it be turned on; a linked method is priced by its link alone, so `pg_shipping_label_rate()` answered `false` and checkout never offered the method, with no log line.
- Now `pg_shipping_method_has_realtime_rate()` asks `pg_label_can($driver, 'rate')` (`shipping-method-label-link.md`). A stored row with the switch on is fixed by a plain save of the method.

## What read clean?
- `pg_shipping_label_rate()`: lines without free shipping, 0 with no call when every line ships free, the fresh (1 day) / stale (7 days) rule, the failed-driver skip for the request, the answer replacing the driver's rows of one zone and parcel, the LIKE prefix escaping of the driver key.
- The pick: the linked service letter case aside, else the cheapest; one amount per service, the lower.
- Base-currency conversion: units per base unit, divided and rounded; a quote with no rate dropped; drivers give hundredths for every currency, as the store keeps them.
- The zone: '' for a national list, else `<CC>-<zip>` without spaces; the cache compares the parcel's 3- and 2-place figures with the DECIMAL(12,4) columns as equal.
- `includes/fn/container_packing.php`: the fit check and BoxPacker's own weight sum agree; a container heavier than the carrier's limit takes no item.

## What was left?
- `get_shipping_methods()` passes no `ship_to_id` or `city` to the live rate, so Shippo is asked without the city there; the cache key does not hold the city, so it does not change the price.
- The parcel is one box of the largest size of each line and the summed weight (the label's own); a desi-priced service may quote a many-item cart low. A behaviour, not a fault of this area.
- A stored linked method of a service without `rate()` whose switch is still on is left out of checkout until it is saved again. Architect (2026-12-19, agent channel message 3820): it stays so, with no step and no tolerance at read time; without a price a method is not offered (owner, 2026-11-09), and the link exists only since the open version.
