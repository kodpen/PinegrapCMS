---
name: times-on-the-site-clock
description: Which function writes a time of day a person reads (pg_short_time_text(), pg_form_output_time()), which fixed H:i patterns stay as values, and the test that stops a new one
module: core
---

## How is a time of day written for a person?
- On the site's clock (Site Settings > General > Time Format), never with a fixed `H:i` or `g:i A`: "16:05" with 24 hours, "4:05 PM" with 12.
- From a moment: `pg_short_time_text($timestamp, 'time')`. From a stored clock ("16:05"): `pg_form_output_time()`. A `DateTime` in another zone: `->format(pg_time_format_code())`.
- Symptom: a 12-hour site read "16:05" on some screens and mails beside "4:05 PM" on others.
