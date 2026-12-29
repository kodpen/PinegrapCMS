---
name: visitor-long-date
description: The long date a visitor reads on the event page: _pg_sw_long_date(), the order from the page's language, "27 Aralık 2026 Pazar", what the booking widget writes (#18309)
module: widgets
---

## What does the event page write?
- `_pg_sw_long_date()` (`includes/fn/widgets.php`): "dimanche 27 décembre 2026", "Sonntag, 27. Dezember 2026", "domingo, 27 de diciembre de 2026", "27 Aralık 2026 Pazar", "Sunday, December 27, 2026". The pattern is `_pg_sw_long_date_pattern()`, pure.
- The booking widget writes the same in these languages: it takes the browser's `Intl` full date in the page's language (`pg_booking.js`).

## Where does the order come from?
- On a translated page from the language's date format (`pg_tr_locale('date')`, `site_languages.locale_date` or the known list), whatever order the site has. A year-first format ("Y-m-d") says nothing of a written date: the site's order stays.
- On the site's own language from the site's date order (`DATE_FORMAT`): a Turkish site set to month first reads "Pazar, Aralık 27, 2026".

## Where does it differ from pg_date_pattern('long')?
- Turkish, day first: the weekday last, no comma. The panel writes "Pazar, 27 Aralık 2026" (`date-language-pattern.md`).

## And every other written date a buyer reads?
- `get_absolute_time()` (receipt, withdrawal confirmation, order pages) and the "month or older" form of `get_relative_time()` ask `pg_date_reader_order(DATE_FORMAT)` (`core.php`): the order of the language the page or mail is in, else the site's. Clock: the site's.
- The guest parcel lookup writes that language's own form (`pg_shipment_lookup_date_text()`), and "Accepted by the customer on" under a kept legal document has its month as a word (`pg_legal_document_time_text()`, [[paper-date-month-as-word]]).
- A booking's day in figures (mails, text messages, booking page with the days offered for a move, My Account, the receipt's deposit line) is that language's own form, "5.1.2027": `pg_booking_message_context()['date_code']` asks `pg_tr_locale('date')`, else the site's order. Staff texts run in `pg_staff_lang()`, so they keep the site's. The upcoming list: `calendar-upcoming-running-events.md`.
- What the booking page posts is `Y-m`, `Y-m-d` or a Unix time, never the written day.
- Before (#23380) a German customer of a month-first shop read 5 January as "1/5/2027". Before (#23256) a German mail of a month-first shop read "Montag, Dezember 28, 2026", its contract 12.2.2027 above and 12/28/2026 below.

## What was the symptom?
- `/fr/` on a month-first site read "dimanche, décembre 27 2026" (#17920).

Tests: `tests/widgets_record_address_dates_test.php`, `tests/reader_language_date_test.php`, `tests/booking_reader_date_test.php`.
