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
- Turkish, day first: the weekday last, no comma. The panel keeps "Pazar, 27 Aralık, 2026" (`date-language-pattern.md`).
- A language outside the software's catalogue, day first: no comma before the year.

## What was the symptom?
- `/fr/` on a month-first site read "dimanche, décembre 27 2026" (#17920).

Test: `tests/widgets_record_address_dates_test.php`.
