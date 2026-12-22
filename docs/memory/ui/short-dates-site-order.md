---
name: short-dates-site-order
description: pg_short_time_text(): short dates in digits in the site's date order and clock (Workspace times, cart quotes, ERP invoice history); what still prints d.m
module: core
---

## Which function writes a short date in digits?
- `pg_short_time_text($timestamp, $parts)` (`includes/fn/core.php`): "24.12.2026 16:00" with the day first and the 24-hour clock, "12/24/2026 4:00 PM" with the month first and the 12-hour clock. Each setting is read on its own. Plain text, escaped where it is printed.
- `$parts`: `date_and_time` (default), `date_and_seconds`, `date`, `day` (no year), `day_and_time`, `time`.
- It is for a row, a message's head or small print. `get_absolute_time()` ("Thu Dec 24 2026 4:00 PM +03") is for a date that has room: `panel-dates-site-order.md`.

## Which zone does it use?
- The site's, always, as these places did before; `get_absolute_time()` takes the person's (`panel-times-user-time-zone.md`). `ws_time_label()` decides "today" and "Yesterday" in the site's zone too, so the day and the clock agree.

## Where is it used?
- `ws_time_label()` (`includes/workspace/render.php`): every Workspace list, message, note and card that says "16:05", "Yesterday 16:05", "24.12 16:05" or "24.12.2025".
- A poll's closing time (`interact.php`), an agent's limit reset (`agent_card.php`), the head of a message forwarded into a note (`forward.php`; kept in the note as written), the approval link's mail and page (`approval_guests.php`).
- `view_cart_quotes.php` (Valid until, Created) and `edit_erp_invoice.php` (e-Document history rows, Sent At).
- Symptom (#17669): a month-first, 12-hour site read "10.12 10:45" beside a message and "24.12.2026" on a quote.

## What stays as it is?
- Values a form or a script reads: a poll's `closes_date` (`Y-m-d`) and `closes_time` (`H:i`), sort keys, export values.

## What still prints a fixed d.m pattern?
- `ws_day_label()` ("Fri 26.09"): three callers add the year by hand as ".2026" (`ws_talk_day_label()`, `ws_holidays_next_html()`, `ws_mail_invitation_day()`), so it changes together with them.
- `hashMessageWhen()` in `assets/js/workspace.js`, the script's twin of `ws_time_label()` for a message in the # list.
- Other files under `includes/workspace/` with their own `date('d.m…')`: `grep -rn "date('d\.m" pinegrap/includes/workspace`.

Test: `tests/workspace_quote_invoice_dates_test.php`.
