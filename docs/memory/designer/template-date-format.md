---
name: template-date-format
description: A shipped design template gives a bound full date no format of its own, so its page follows the site's Date Format; which one-part formats stay, the sample text, the guard test
---

## Which format does a template give a date?
- None: `$bind('show_date')`, no `_bindFormats`. The page then writes it with `pg_sw_default_date_format()` each time it is drawn, so a later change of the setting is followed.
- The sample text beside it is `date(pg_sw_default_date_format('date'), …)`, what the page will write.
- A part alone may have one: `d`, `m`, `m.Y`, `D` in a date tile read the same in both orders. `relative` too.

## What was the symptom?
- On a month-first site the Planetarium's show and night facts and the Zoo's event page read "24.12.2026" (`d.m.Y` stored with the page). Pages made before keep what they hold; the format is emptied in the Studio, in the box under the binding.

## What stops a new one?
- `test_script_dates_site_format_templates` (`tests/script_dates_site_format_test.php`): no `d.m.Y` or `m/d/Y` in `includes/design_templates/`.
