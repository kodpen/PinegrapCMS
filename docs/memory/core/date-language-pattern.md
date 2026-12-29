---
name: date-language-pattern
description: A written date per panel language: pg_date_pattern(), pg_date_day_dot(), pg_date_of_word(), pg_date_bare(); German (#12772), Spanish (#17547), French "mardi 1 décembre 2026" (#17634)
module: core
---

## Where does a date's pattern come from?
- `pg_date_pattern($size, $date_format, $year, $language)` in `includes/fn/core.php` gives the `date()` pattern; `get_absolute_time()` ('long', 'short') and the month-or-older fallback of `get_relative_time()` ('plain') read it. The day and month names it writes are English and are swapped for the panel language's names after (`strtr()`, `pg_short_month_names()`).
- `pg_list_period_date()` / `pg_list_period_heading()` (`includes/fn/list_period.php`) and `pg_a11y_statement_date_text()` (`includes/fn/widgets_accessibility.php`, a visitor page) build their text by hand and ask `pg_date_day_dot()` for the full stop, `pg_date_of_word()` for the word.
- `ws_written_day_pattern()` (`includes/workspace/recurrence.php`) heads the Workspace's Today page and the Decision Timeline, always day first: German, Spanish and French take the long pattern ("mardi 22 décembre"), English keeps "22 December, Tuesday", Turkish writes "22 Aralık Salı" without a comma.
- A task's yearly repeat ("Jedes Jahr am 24. Dezember", "el 24 de diciembre") takes `ws_written_day_month_pattern()`: the same pattern without its weekday. The repeat menu (`workspace_recurrence.js`) gets it as the text `repeat_day_month` ("{1}. {2}"), so the script has no rule of its own (#17913; German read "24 Dezember").
- A paper: paper-date-month-as-word.md.
- No JavaScript twin: `pg_datetime.js` only reads the numeric input order.

## Which patterns does each language get?
- English and Turkish, day first: 'l, j F Y', 'D j M Y', 'j M Y'; month first: 'l, F j, Y', 'D M j Y', 'M j Y'.
- The comma before the year belongs to the month-first order alone ("December 25, 2026"), in every language. Before, a Turkish dashboard read "Cuma, 25 Aralık, 2026" and an English day-first one "Friday, 25 December, 2026".
- German, day first: 'l, j. F Y', 'D., j. M Y', 'j. M Y' → "Dienstag, 1. Dezember 2026", "Mo., 17. Mai 2021", "31. Okt. – 1. Dez. 2026".
- Spanish, day first: "martes, 1 de diciembre de 2026", without the year "martes, 1 de diciembre"; the short month name takes no word: "mar 1 dic 2026", "31 oct – 1 dic".
- French, day first: "mardi 1 décembre 2026", no comma; short "mar. 1 déc. 2026".
- German, Spanish and French with the month-first order the site chose keep the English pattern (panel; for a buyer: [[visitor-long-date]]).

## How does a language get the German form?
- The line in `pg_software_language_catalog()` carries `'day_dot' => true`; `pg_date_day_dot($language, $date_format)` reads it for the day-before-month order only. The language is `lang(['info' => true])` when not given.
- Before #12772 the pattern came from the site's date order alone, so a German panel showed "Dienstag, 1 Dezember, 2026" and "Mo 17 Mai 2021".

## How does a language get the Spanish form?
- Its catalogue line carries `'date_of' => 'de'`, the word written between the day, the month's full name and the year; `pg_date_of_word()` gives it for the day-before-month order only, '' for a language without the flag. A language that needs no flag gets the English pattern.

## How does a language get the French form?
- Its catalogue line carries `'date_bare' => true`; `pg_date_bare()` reads it for the day-before-month order only and `pg_date_pattern()` leaves the comma after the weekday out as well. The hand-built dates have no comma day first, so they need nothing.
- The first of a month is "1 décembre", not "1er décembre": a pattern is built without knowing the day, so the catalogue line cannot carry it.

## What pins it?
- `tests/date_language_pattern_test.php`: the patterns for de, es, fr, tr and en, the German, Spanish and French period headings, the accessibility statement, and no pattern built by hand left in `core.php`. `tests/workspace_written_day_test.php`: the Workspace's days and the yearly repeat in the five languages.
