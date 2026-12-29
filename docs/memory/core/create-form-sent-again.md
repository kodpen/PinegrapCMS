---
name: create-form-sent-again
description: Key codes, volunteer programmes and shifts, queue places, stock counts and booking services sent again after a lost answer are made once; why a booking service needs no form key
module: form_saved_once, booking_resource_settings
---

## What went wrong?
- The line dropped after the server had saved a new record. The button pressed again made a second one: a batch of 5 key codes became 10 valid codes (#23314); a programme, shifts, a queue place, a stock count and a booking service stood twice (#23316).

## Which forms carry a key?
- `includes/fn/form_saved_once.php` with these names: `add_key_code`, `volunteer_programme_add`, `volunteer_shift_add`, `queue_place_add`, `erp_stock_counts`. Only the create form carries it; an edit writes the same row again.
- The second send says "This form was saved already, so nothing was saved again. To add another one, open an empty form." and goes where the first one went. A form opened anew has a new key, so the same record wanted twice is still made.

## Why has a booking service no key?
- Settings > Bookings is one form for every row, saved many times, so a key of the form would refuse the next save.
- The add drawer posts the place after the last service (`booking_service[new][order]`). A new service equal in every value and in its place to a stored one is that one: `pg_booking_settings_service_added()`. A pane drawn after the save has the next place, so the same service wanted twice is added.
- The settings dialog reads the pane anew before it posts and took the new place from it. The fields of a filled-in add form now go together (`pgSettingsKeepOthers()`, `ui/site-settings-after-tidy-hunt.md`).

## What is left?
- Settings > Bookings > Rooms and equipment, several added at once ("How many" above 1): sent again, the next free numbers are taken, so 3 rooms become 6. One room alone is refused by its name. #23400.

## Where is it tested?
- `tests/form_saved_once_records_test.php`, `tests/settings_left_open_test.php`.
