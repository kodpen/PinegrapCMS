---
name: content-translation-booking-texts
description: The site's own booking texts (message after booking, time just taken) in the site translation: listed under Bookable services, where they are translated, which save opens a job
module: widgets_booking, translate
---

## Which texts are these?
- "Message after booking" and "Message when the time was just taken" of Settings › Bookings (`config_text` `booking_texts`, keys `done` and `taken`). An empty box is the software's wording, which `lang()` translates.

## Where are they on the Translations screen?
- In the group "Bookable services": every service a visitor can book carries both as its own texts (fields `done`, `taken`), so "Used in:" names the services, and with no service open to booking neither is listed.
- `pg_tr_booking_text_segments()` (`includes/translate/content.php`) makes them; the stored value is read from the table, not through `pg_config_text()`, which keeps the first value it read for the whole request.

## Where are they translated?
- In `pg_booking_widget_done_text()` and `pg_booking_widget_taken_text()` (`includes/fn/widgets_booking.php`) with `pg_tr_data_text()`: the widget gets them in a JSON answer and in `data-pg-booking`, which the pass over the finished page does not read. `book_with.php`, `booking_manage.php` and the deposit's last words call the same two.

## Which save opens a job?
- A save of Settings › Bookings that changed one of the two: one job a language with "Translate on save", scope `group:services`.

## Why?
- Before, neither was listed and a visitor of a translated page read them in the site's own language (issue #18465).

Related: docs/memory/core/content-translation-named-rows.md, docs/memory/designer/booking-widget-confirm.md
