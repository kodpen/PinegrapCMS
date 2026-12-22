---
name: panel-datetime-control-hunt
description: Bug hunt of the panel date, date-and-time and time control (pg_datetime.js): what it fixed, what read clean, what was left
---

## What did the hunt fix?
- Enter in the time row's Hour or Minute box of a calendar drawn inside a `<form>` (Bundle settings' Publish time, a drawer) submitted the form half edited, and the form posted `hour` and `minute`. `outOfForm()` in `assets/js/pg_datetime.js` gives a focused time box `form="pg-vc-no-form"`; Enter still fires its change, which the library reads.
- A date before 1000-01-01 (a typed 1/1/0999) or after the library's last day, 2470-12-31 (a stored 31/12/9999 "no end"), threw "Invalid time value" in vanilla-calendar-pro, and no day could be picked until the page was loaded again. `shownDate()` gives `attach()` and `set()` no such date: the calendar opens on no date; the box keeps its text.
- `parseTime()` reads the dotted `17.30`, the Turkish way, as the dotted date `13.11.2026` is read (`form-date-whole-value.md`). Refused, it emptied a native time store and a text store posted it for the server to refuse.
- A popup that fits neither below nor above its field: `ui/panel-date-field-opt-in.md` ("Where does the calendar open?").

## What read clean?
- Typing in the time row (24 and 12 hours, AM/PM, midnight and noon), Tab and Shift+Tab through it, Done, Escape and Tab from Done in a modal `<dialog>`, the drawer's on-demand calendar, `set()` after typed text, Turkish day names with Monday first, the popup kept inside a 390 px window's right edge.

## What was left?
- An empty time-only field shows 00:00 in its popup and Done writes nothing: writing midnight on Done would be a behaviour change, not taken.
- A drawer's calendar keeps the theme it was drawn with until it is drawn again; a popup follows a theme change on its next show.

## Where is it tested?
- `tests/pg_datetime_hunt_test.php` (Node, a fake document and a stand-in for the library).

Related: docs/memory/ui/pg-datepicker.md, docs/memory/ui/pg-datepicker-first-day.md, docs/memory/ui/panel-date-field-opt-in.md, docs/memory/ui/pg-date-stores.md
