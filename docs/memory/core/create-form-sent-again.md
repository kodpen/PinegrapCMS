---
name: create-form-sent-again
description: Key codes, cart quotes, volunteer programmes and shifts, queue places, stock counts and booking services sent again after a lost answer are made once; why a booking service needs no form key
module: form_saved_once, booking_resource_settings
---

## What went wrong?
- The line dropped after the server had saved a new record. The button pressed again made a second one: a batch of 5 key codes became 10 valid codes (#23314); a programme, shifts, a queue place, a stock count and a booking service stood twice (#23316).

## Which forms carry a key?
- `includes/fn/form_saved_once.php` with these names: `add_key_code`, `volunteer_programme_add`, `volunteer_shift_add`, `queue_place_add`, `erp_stock_counts`, `add_cart_quote`. Only the create form carries it; an edit writes the same row again.
- The second send says "This form was saved already, so nothing was saved again. To add another one, open an empty form." and goes where the first one went. A form opened anew has a new key, so the same record wanted twice is still made.

## What about a cart quote, whose link is shown once?
- Sent again, two quotes stood and nobody had the first one's link (#23313). Now the second sending opens the first quote (`view_cart_quotes.php?id=`). The first save's notice with the link still waits in the session when the list was never drawn, so it is shown there; else "press New link" says how to get one.

## Why has a booking service no key?
- Settings > Bookings is one form for every row, saved many times, so a key of the form would refuse the next save.
- The add drawer posts the place after the last service (`booking_service[new][order]`). A new service equal in every value and in its place to a stored one is that one: `pg_booking_settings_service_added()`. A pane drawn after the save has the next place, so the same service wanted twice is added.
- The settings dialog reads the pane anew before it posts and took the new place from it. The fields of a filled-in add form now go together (`pgSettingsKeepOthers()`, `ui/site-settings-after-tidy-hunt.md`).

## What about rooms and equipment?
- Several added at once took the next free numbers when sent again: 3 rooms became 6 (#23400). The add drawer posts its place too (`booking_resource[new][order]`), and `pg_booking_resources_added()` compares the names and values that stand from there. One alone, refused before as a name in use, is saved as well.

## Where is it tested?
- `tests/form_saved_once_records_test.php`, `tests/settings_left_open_test.php`, `tests/booking_resource_settings_test.php`.
