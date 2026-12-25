---
name: workspace-dates-in-scripts
description: PGWsDates.text() (workspace_dates.js) writes a moment in the site's date order, clock and zone in the Workspace's scripts, the browser twin of pg_short_time_text(); who uses it
---

## How does a Workspace script write a date in digits?
- With `window.PGWsDates.text(seconds, parts, zone)` (`assets/js/workspace_dates.js`, in the `backend` bundle; outside the Workspace: `core/script-dates-site-format.md`), never `toLocaleString()`. `parts` are those of `pg_short_time_text()`: `date_and_time` (default), `date`, `day` (no year), `day_and_time`, `time`; `iso` is a date field's value (`YYYY-MM-DD`). `zone` is the kit's `cfg.timezone`; a zone the browser does not know falls back to its own.
- The order and the clock come from `datetimepicker_options` (`get_date_picker_format()`), which `CFG` does not hold, else from `window.pgSiteDates`. Without both: day first, 24 hours.
- Symptom (#18242): a month-first, 12-hour site with a Turkish panel read "22.12.2026 12:45" in copied messages and on cards, beside a message time "12/22 12:45 PM".

## Who uses it?
- Copied messages (`copySelected()`), a rule's last runs in a board's Automations, a page card's versions, a Data table card's "changed" day after a week, My highlights, a channel's Memory (last change, "until"), the conversation timeline.
- The task drawer: a repeat's end and next copies (`workspace_recurrence.js`), the due and start chips and the due time (`workspace_task_read.js`). A `YYYY-MM-DD` day is handed over as noon UTC with the zone `UTC`, so no zone moves it.
- `dmy()` of `workspace.js` (the kit's `h.dmy`), which writes a `YYYY-MM-DD` day this way: the calendar's coming copies, "moved from", a task's and an event's span, My Calendar, the timeline's date filter; the drawer's "The reminder goes on …" and "No time is set, so …" (`faceText()`: the typed time as it is, no zone); a page's day in the notebook import lists (#19824).
- The timeline and the runs wrote the month as a word ("22 Ara"); they now write "22.12" or "12/22" as the message times do, and add the year to an earlier year's time.
- The date field of a memory entry's form opens with the site's day (`iso`), the zone the server reads it in (`ws_memory_panel_expiry()`). It took the browser's day before, a day off for a reader in another zone.

- The time under a message (`clockText()`, `workspace.js`): it took the panel language's clock ("04:05 PM" on a 24-hour site with an English panel).

- A clock the server hands over as `HH:MM` (a plan's or event's hours, the timeline, a person's local time, My Calendar's hour labels): `PGWsDates.clock()`; `24:00`, the day's end, is "12:00 AM" with 12 hours.

## What keeps the panel language's order?
- A day written in words: the line over a day's messages (`dayLineText()`, "Thursday 31 December").

## Where does the line over a day's messages cut the days?
- At midnight in the site's zone (`CFG.timezone`), as the time under a message and `ws_time_label()`'s "Yesterday" do; a person's own zone moves none of them. `dayKey()` is `PGWsDates.text(…, 'iso', CFG.timezone)`, the line `PGWsDates.words()`, and its year is compared with this year in that zone.
- Symptom: both read the browser's zone, so a message of 23:30 stood under the next day for a reader further east.

## What else reads the options itself?
- `hashMessageWhen()` (`workspace.js`) and `when()` (`workspace_flow.js`) read the same options with code of their own.

Test: `tests/workspace_dates_in_scripts_test.php`.
