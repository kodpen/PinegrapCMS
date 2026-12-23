---
name: begins-and-ends-on-a-day-hunt
description: Bug hunt of content that begins and ends on a day (2026-12-23, #18511): page cache over midnight, a shipping method's period, the text of a quote e-mail; what was read clean
module: page_cache
---

## What was the area?
- Things a site owner starts on one day and stops on another, followed over the evening before, the day itself and the minute after the end.
- Offers, timed prices, feeds, application programmes, scheduled publishing and event sale ends are in #18480, membership days in #18484.

## What was fixed?
- A page stored by the page cache in the evening was served after midnight for the rest of its life, so a day that had ended still showed. A stored page now ends with the site's day it was drawn on (`pg_page_cache_day_end()`; `platform/page-file-cache.md`).
- Shipping method: an End Time before the Start Time was saved and no checkout ever offered the method, with no word why. `pg_shipping_method_form_errors()` refuses it on End Time, as the API does.
- The same form's dates fold said "Offered until" of a method that had ended or not begun. `pg_shipping_method_form_dates_state()` says "Offered from", "Offered until" or "Ended on".
- The e-mail of a sales quote said "It is valid until" with a day already over (an ended quote, an accepted one mailed again). `erp_quote_mail_text()` says "It was valid until" after that day; the day itself still counts.

## What was read and is right?
- Last day counts, same rule everywhere: ERP quotes (screen, list, guest link, Workspace tag), cart quotes, key codes, folder access, API applications (stored as the end of the day), store credit, volunteer documents.
- Overdue in the ERP starts the day after the due day (invoices, expenses, cheques).
- Timed links read one clock in the page and the list: guest, share, prototype, launch summary, accountant links.
- An offer announced on WhatsApp before it starts is meant.

## What does a form or a poll do about a closing day?
- Custom forms have no closing date of their own; only application programmes do.
