---
name: bug-hunt-areas-checkout-shipping-address
description: Bug hunt of the checkout's Shipping Address and Arrival step (2026-12-02): widget and handler; what was fixed, the issue opened, what read clean
module: widgets_shipping_address
---

## What was the area?
- The Shipping Address and Arrival system widget (`includes/fn/widgets_shipping_address.php`) and its handler `shipping_address_and_arrival.php`: the recipient gate, the address boxes and their checks, country and state lists, the requested arrival date, the custom shipping form, the liveform errors, the redirect on, the verified address box. Hunted in the PR titled "Bug hunt — checkout shipping address and arrival".
- Not read again: the address book writes (`commerce/address-book-save.md`) and the array `ship_to_id[]` error page, fixed before.

## What did it fix? (its PR lists each with file and line)
- The handler's required-field errors were English on every site ("First Name is required." under a Turkish form): each now goes through `lang()`, the custom day's with `{var:1}`.
- A custom requested day before today was refused as "We could not find a shipping method …"; it is now refused with the passed-day words (`pg_arrival_date_passed()`), as the express checkout does.
- The widget's custom day box had no bounds and its list its own SQL: it now has `min` today and `max` the date's latest day (`pg_sa_custom_day_bounds()`), the list reads `pg_arrival_dates_offered_sql()`, and a stored day that has passed is not filled back.
- A recipient whose stored arrival choice had ended opened with no radio checked and no default: `pg_sa_start_arrival_choice()` keeps a stored choice only while offered.

## Which issue did it open?
- #12882: a widget page with no Next page sends the shopper to the home page after a valid address (needs a decision on the fallback).

## What read clean?
- The recipient gate: the handler compares `ship_tos.order_id` with the session's order, and `init.php` drops a completed order from the session; the widget refuses complete and exported orders.
- Values typed before a refused post come back from the liveform, every one printed through `pg_sw_attr_value_html()`; the tokens are escaped once.
- The state rule (required when the country has states), the zip code rule, the Turkish city fix (`pg_place_liveform_fix()`) and district save before the address book write; the verified box's labels and its fill script.
- A posted `ship_to_id` with letters after its digits is matched by MySQL's cast and carried into the redirect; only a hand-made post reaches it, and the next page then shows its no-recipient block.
