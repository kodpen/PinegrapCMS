---
name: script-dates-site-format
description: How any script writes a date - PGWsDates.text() in digits, .words() in letters; window.pgSiteDates (the site's order, clock, zone); who uses it, what stays with the browser, the guard test
module: core
---

## Which function writes a date in a script?
- `window.PGWsDates` (`assets/js/workspace_dates.js`), never `toLocaleDateString()`, `toLocaleString()` or `toLocaleTimeString()` on a date: with no language the browser's order is written, with the panel's language that language's order and clock, neither of them the site's.
- `text(seconds, parts, zone)`: digits, the twin of `pg_short_time_text()` (`workspace/workspace-dates-in-scripts.md` lists `parts`).
- `words(seconds, shape, zone, lang)`: a day with its month or weekday in letters, in the panel's language and that language's own order ("24. Dezember 2026", "December 24, 2026"). `shape` never holds an hour; the time beside it is `text(seconds, 'time')`.
- A `Y-m-d` day or a wall clock goes in as `Date.UTC(…) / 1000` with the zone `UTC`, so no zone moves it.

## Where does it learn the site's settings?
- `window.pgSiteDates` (`pg_site_dates()`, `includes/fn/core.php`): `dateFormat`, `timeFormat` in the picker's shapes and `zone`, the zone of `get_absolute_time()` (the person's own, else the site's). `datetimepicker_options` wins where the page has it; both say the same.
- The panel's head prints it (`output_control_panel_header_includes()`) and the `backend` bundle brings the functions. Two pages without that head bring both themselves: the image editor on a site page in Edit mode, the prototype's viewer with comments. A new page outside the panel does the same with `pg_site_dates_js()`.
- With no `zone` argument a moment is written in that zone, not the browser's: a browser elsewhere showed another day than the list beside it.

## Who uses it outside the Workspace?
- Digits: the assistant's request list, the picker's list, the document head's tooltip, the prototype's comments and verdict (viewer and designer), History (revisions, snapshots, autosave), "Saved … by …", the share links, a page's schedule.
- Letters: the document head's "saved" on an earlier day, the queue screens' "Last refreshed …", Activity's day heads (their days are the same zone's, `pg_designer_activity.js`), Clean up, the style guide, the printed site map, a record edited in the preview (the page's language).

## Which sample dates does the canvas show?
- Those the server writes: `software_date_samples` (`designer_screen.php`) holds today as `date`, `datetime` and `statement` (the accessibility statement's date with its month in letters, `pg_a11y_statement_date_text()`). The script put the day first on every site and took the browser's day.

## What stays with the browser's `Intl`?
- A visitor's page in the page's language with the month in letters (`pg_booking.js`, `pg_course.js`), the designer's drawing of it, and days in letters in the Workspace. Numbers are another matter (`ui/panel-script-number-format.md`).
- `tests/script_dates_site_format_test.php` names each with the lines it may hold and fails on a new one.
