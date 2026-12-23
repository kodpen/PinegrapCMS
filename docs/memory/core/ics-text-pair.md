---
name: ics-text-pair
description: One escape and one fold for every calendar file (.ics): pg_ics_text() and pg_ics_fold() in includes/fn/ics_text.php; what they clean, who calls them, why each caller loads the module itself
module: ics_text
---

## Which function writes text into a calendar file?
- `pg_ics_text()` for a text value: backslash, semicolon, comma and line break escaped, the three line ends read as one, other control characters except the tab dropped, broken UTF-8 replaced.
- `pg_ics_fold()` for each whole line: at most 75 octets, never inside a UTF-8 character.
- A new calendar file calls these two and has no pair of its own; `tests/ics_text_test.php` looks for one in the three writers.

## Who calls them?
- The site event's file (`pg_calendar_event_ics()`, the event tickets' "Add to calendar" too), the booking's (`pg_booking_ics()`) and the Workspace's calendar address (`ws_ics_calendar()`).

## What changed for the site event and the booking?
- Until CL3 of the merging plan they had a pair of their own that cleaned nothing: a control character in a name went into the file, which RFC 5545 forbids, and the fold never ended on a long run of broken UTF-8.
- A valid text is written byte for byte as before; the test holds the three files recorded before the change.

## Why does each writer load the module itself?
- Three callers need it, so it has no line in `functions.php` (`functions-php-split-rules.md`), and a test that loads one writer alone still works.

## What is not cleaned?
- A value that is not text: a URL (`URL`, `CONFERENCE`), which each writer checks its own way, and the site event's PRODID, where only control characters are dropped.

Related: docs/memory/commerce/calendar-event-ics.md, docs/memory/core/functions-php-split-rules.md
