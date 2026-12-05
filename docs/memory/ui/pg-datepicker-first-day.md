---
name: pg-datepicker-first-day
description: The first day a date calendar offers: 1000-01-01 unless the field has a min, because vanilla-calendar-pro's own 1970-01-01 drew every earlier day disabled (a birth date could not be picked)
module: site_datetime
---

## Which days can a date calendar pick?
- From 1000-01-01, or from the field's own first day: a native input's `min` (`boundsOf()` in `pg_fields.js`), a select triplet's first year. The last day is the field's `max`, else the library's own (2470-12-31).
- `attach()` in `assets/js/pg_datetime.js` sets `dateMin` to `FIRST_DAY` when the caller gives none; `parseDate()` reads four-digit years only, so the calendar reaches as far back as typing does.

## Why not the library's default?
- vanilla-calendar-pro's `dateMin` is 1970-01-01: every earlier day was drawn disabled, a typed 3/5/1965 showed greyed out, and a birth date on a site or panel form could not be picked (bug hunt of the date-and-time control).
- The booking month (`month()`) keeps the caller's bounds: it offers only free days.

## Where is it tested?
- `tests/pg_fields_test.php`, `test_pg_fields_calendar_reaches_days_before_1970`.

Related: docs/memory/ui/pg-datepicker.md, docs/memory/ui/datetime-control-history.md
