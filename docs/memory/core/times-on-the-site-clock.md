---
name: times-on-the-site-clock
description: Which function writes a time of day a person reads (pg_short_time_text(), pg_form_output_time(), PGWsDates.clock()), which fixed H:i patterns stay as values, and the test that stops a new one
module: core
---

## How is a time of day written for a person?
- On the site's clock (Site Settings > General > Time Format), never with a fixed `H:i` or `g:i A`: "16:05" with 24 hours, "4:05 PM" with 12.
- From a moment: `pg_short_time_text($timestamp, 'time')`. From a stored clock ("16:05", an hour of a setting): `pg_form_output_time()`. Beside a day of another shape, or a `DateTime` in a person's zone: `pg_time_format_code()`.
- In a script, a clock the server hands over: `PGWsDates.clock()` (`core/script-dates-site-format.md`).
- Symptom: a 12-hour site read "16:05" in volunteering shifts, the calendar of sends, My Calendar, the Planning Board, Today, a person's status, a signature and an order's timeline beside "4:05 PM" elsewhere.

## Which day stays beside the clock?
- The place's own: "2026-12-24 4:05 PM" where it wrote `Y-m-d` (Accessibility report, first seen of a device, WhatsApp's last check). Only the clock follows the setting.
- An order view widget with a chosen date format takes the clock of `pg_sw_default_date_format()`; another language's page keeps 24 hours there.

## Which fixed patterns stay?
- A value: a time field, a comparison, a key, a sort order, an API or MCP answer (`start_time`, `clock.time`, `events[].time`), iCal, a file, a line told to a model, the VAT note kept on an invoice, the firewall's page (`waf.php` runs before the settings).
- A sentence of the panel that the API passes on (an inbox line, `until_words` of a status) follows the site's clock; the moment beside it does not change.
- `tests/times_on_the_site_clock_test.php` names each file with the most it may hold and fails on a new one.

## What does the designer's canvas show for an event?
- `pg_sw_event_date_samples()` (`widgets.php`), handed over in `software_date_samples.event`: 23 September 2026, 10:00 to 12:00, in the site's order and clock.
