---
name: bug-hunt-areas-site-datetime
description: Bug hunt of the site date-and-time control (2026-12-08): required date marks and focus, other languages' week start, the booking week fixed; what read clean
---

## Which area was hunted?
- `includes/fn/site_datetime.php`, `assets/js/pg_datetime.js`, the site mode of `assets/js/pg_fields.js`, `assets/css/pg_datetime_site.css`, `assets/js/pg_booking.js` (the month), and the renderers that print the hooks: `get_form_info()` rows, the express order and cart dates, the order form widget, the custom form bind marker, designer forms' native inputs and their check script (`pg_cf_validation_script()`).

## What did the hunt fix?
- A required date, date-and-time or time field whose store is hidden: focus went to the hidden store (typing blind), the error text sat above the field, the box had no `aria-required` or `aria-invalid`, and a checked designed form drew a green tick over the empty date (`ui/site-date-required-marks.md`).
- A site language outside the shipped list (French, Spanish, Arabic front-end pages) started every calendar on Sunday; `pg_software_language_first_day()` now reads CLDR week data (`core/language-first-day.md`), and the picker options write a Saturday start too.
- The booking widget's month started on Monday in Turkish only (a German page showed Sunday first); it now takes the page's picker options, as the date fields do.
- Tests: `tests/site_datetime_hunt_test.php`, `tests/software_languages_test.php`.

## What read clean?
- `pg_site_datetime_inject()`: the two patterns, once a page, a page with the panel's tags left alone, the last `</body>`, no e-mail; the bind marker and `hookNative()`.
- Parse and write of every store: site text, ISO, `hh:mm`; a 12-hour and a 24-hour site through the box, a pick and the time row (Chromium: `26/10/2026 5:15 PM` kept, AM/PM toggle, `12:30 AM` to `00:30`). No `Date()` parse, so no time-zone shift; the booking month counts the site's today.
- Keyboard: ArrowDown into the calendar, Tab to the day, arrows, Enter writes the store. Month and day names follow the page language (German checked).
- Server reading: `validate_date()`, `pg_native_date_value()`, the arrival date posted to `get_shipping_methods`.

## What was opened?
- A site-mode page in Chromium (Playwright) with vanilla-calendar-pro 3.4.0 and Bootstrap 5.3.8: classic required date-and-time, native date and time; a designed form with its check script, before and after the fix.

## What was left?
- The browser's own "Please fill out this field" bubble still points at the hidden store's spot (left of the box); focus and the calendar are on the box.
