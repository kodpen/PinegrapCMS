---
name: short-dates-site-order
description: pg_short_time_text(): short dates in digits in the site's date order and clock (Workspace times, cart quotes, ERP invoice history); what still prints d.m
module: core
---

## Which function writes a short date in digits?
- `pg_short_time_text($timestamp, $parts)` (`includes/fn/core.php`; its `date()` pattern alone: `pg_short_time_pattern()`): "24.12.2026 16:00" with the day first and the 24-hour clock, "12/24/2026 4:00 PM" with the month first and the 12-hour clock. Each setting is read on its own. Plain text, escaped where it is printed.
- `$parts`: `date_and_time` (default), `date_and_seconds`, `date`, `day` (no year), `day_and_time`, `time`.
- It is for a row, a message's head or small print. `get_absolute_time()` ("Thu Dec 24 2026 4:00 PM +03") is for a date that has room: `panel-dates-site-order.md`.

## Which zone does it use?
- The site's, always, as these places did before; `get_absolute_time()` takes the person's (`panel-times-user-time-zone.md`). `ws_time_label()` decides "today" and "Yesterday" in the site's zone too, so the day and the clock agree.

## Where is it used?
- `ws_time_label()` (`includes/workspace/render.php`): every Workspace list, message, note and card that says "16:05", "Yesterday 16:05", "24.12 16:05" or "24.12.2025".
- `ws_day_label($date, $with_year)` (`render.php`): "Fri 26.09" or "Fri 09/26". A caller asks for the year with the second argument, never adds ".2026" behind the label ("Thu 12/31.2026").
- A poll's closing time (`interact.php`), an agent's limit reset (`agent_card.php`), the head of a message forwarded into a note (`forward.php`; kept in the note as written), the approval link's mail and page (`approval_guests.php`).
- `view_cart_quotes.php` (Valid until, Created) and `edit_erp_invoice.php` (e-Document history rows, Sent At).
- The cart quote's and the reorder link's page ("This link works until …"), the customer's printed invoice, an ERP account's "asked …" (e-Invoice), E-mail sending's "Last test …" (`mail_sending_rows.php`), the certificate alert (`ops_alerts.php`; a notification keeps the format of its day).
- The day labels of the orders chart (`view_orders.php`); a month's label stays "04.2027". In the installer, the last step of an unfinished restore (#19824).
- Symptom (#17669): a month-first, 12-hour site read "10.12 10:45" beside a message and "24.12.2026" on a quote.

## What does the installer use?
- `pg_install_short_time_text()` (`core.php`): the installer and the upgrade screen run without `init.php`, so `DATE_FORMAT` is not defined there. It reads `date_format` and `time_format` of the `config` row; with no site or no connection it takes the two a new site in the installer's language starts with (`pg_install_time_formats()`, `platform/install-language-date-format.md`).
- `pg_short_time_text()` alone would write the month first there on every site.
- The zone there is the person's own, else the site's, else the server's (`pg_install_zone()`, `platform/install-version-news.md`).

## What stays as it is?
- The day's shape of an export file: `workspace_notes_export.php`, `workspace_channel_export.php` (the print pages' clock follows the site), `includes/erp/export.php`.
- Values a form or a script reads: a poll's `closes_date` (`Y-m-d`) and `closes_time` (`H:i`), sort keys, export values.

## What still prints a fixed d.m pattern?
- Under `includes/workspace/`: `workspace/workspace-dates-site-format.md` names what stays.
- A design's own format, stored with it by the person who typed it. The shipped templates give a full date none, so it follows the site (`designer/template-date-format.md`).
- Scripts: `core/script-dates-site-format.md`.

Tests: `tests/workspace_quote_invoice_dates_test.php`, `tests/workspace_dates_site_format_test.php` (the installer too).
