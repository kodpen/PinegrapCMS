---
name: checkout-arrival-date-offered
description: Which arrival dates the checkout offers (pg_arrival_dates_offered_sql()): status, Start and End Date, the arrival day itself; who reads it; which shipping cut-off counts
module: shipping, store_lookups
---

## Which arrival dates does the checkout offer?
- One that is enabled, `start_date` today or earlier, `end_date` + `ECOMMERCE_END_OF_DAY_TIME` still ahead, and a fixed `arrival_date` today or later (a custom one and a blank As soon as possible one, `0000-00-00`, have no fixed day). `pg_arrival_dates_offered_sql($end_of_day_time)` (`includes/fn/shipping.php`) builds that condition; a setting that is not `H:i` / `H:i:s` reads as `23:59:59`. `CURRENT_DATE()` is the site's date (`init.php` sets the database time zone).
- An arrival date whose End Date lies after its Arrival Date was offered until the End Date, past its day; picking it ended in "Sorry, we could not find a shipping method that would guarantee delivery … by the Requested Arrival Date" (#13933). Its day ends the offer now, and the End Date field says so ("Not offered after the Arrival Date, even before this date.").
- Every checkout list and check reads the helper; none inlines the window: the classic pages (`get_shipping_address_and_arrival.php`, `get_express_order.php`), the Express Order purchase (`express_order.php`), the designed Express Order and Shipping Address widgets, and the shipping cut-off lookup. All Shipping Arrival Dates' "Inactive" follows the same rule (`pg_arrival_date_offered_at()`).

## Which shipping cut-off counts?
- `pg_arrival_date_cutoff($day, $method_id)` (`includes/fn/store_lookups.php`): the latest cut-off of the method on an offered arrival date of that day. `get_shipping_methods()`, the forced-method check in `shipping.php`, both lists in `get_shipping_method.php` and the arrival date check of `shipping_address_and_arrival.php` use it. Before PR #13926 a disabled or ended arrival date on the same day could take the method away.
- The shipping address step's check read the cut-off by the day alone until the step's bug hunt (`shipping-address-step-hunt.md`).

Related: docs/memory/commerce/checkout-requested-arrival-date.md
