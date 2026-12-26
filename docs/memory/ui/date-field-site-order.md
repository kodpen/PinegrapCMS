---
name: date-field-site-order
description: Where a date field learns whether the day or the month comes first: the settings on the tag of pg_datetime.js carry the site's order and first weekday, so no screen can forget it; the screens that did
module: core
---

## Where does a date field get the site's order?
- From the tag of `assets/js/pg_datetime.js` itself: `data-pg-calendar` holds `dateOrder` (`month_day` or `day_month`) and `firstDay` (0 is Sunday), from `pg_calendar_settings()`. `pg_fields_script_tags()` (panel, Workspace) and `pg_site_datetime_scripts()` (site pages) are the only places that print that tag.
- `dateOrder()` in `pg_datetime.js` reads the tag first, then `date_picker_format` / `datetimepicker_options`, then the panel head's `pgSiteDates`; day first only when a page has none of them.
- The tag wins over the page's own options: the server reads the date in the site's order (`prepare_form_data_for_input()`), whatever the page says. The order never comes from the language; a person has no date order of their own.

## Must a screen still print get_date_picker_format()?
- Not for the order or the first weekday. It still gives scripts that write dates themselves (`workspace_flow.js`, `workspace.js`, `pg_booking.js`) the options they read, so screens that print it keep it.

## Which symptom did it fix?
- Screens that printed `pg_fields_script()` alone fell back to day first. On a month-first site Pages > Content review stored `12/01/2026` (1 December) as 12 January without a word, Stock movements and the period of Visitors wrote a picked 5 December as `5/12/2026`, which the server read as 12 May (#21010, PR #21022).
- With the month first, `31/12/2026` is no date: a text field sends it for the server to refuse, a native store is emptied.
- Languages other than Turkish whose week starts on Monday or Saturday had Sunday first on those screens.
- Dates stored wrongly before are left: they cannot be told from right ones.

## What keeps it that way?
- `tests/date_field_site_order_test.php`: the tag names the order, no other PHP file prints a tag of the control, and the fields under Node with the tag as the page's only word on the order: typed, pasted, picked, cleared, drawn later in a drawer.

Related: docs/memory/ui/pg-datepicker.md, docs/memory/ui/panel-date-field-opt-in.md, docs/memory/ui/pg-date-stores.md
