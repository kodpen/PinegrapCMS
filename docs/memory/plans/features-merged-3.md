---
name: features-merged-3
description: Plan (owner 2026-12-22), third file of the merging steps: calendars share the repeat rule, the .ics text, the weeks of a month and one grid; the panel's site calendar on that grid; CL steps
priority: 6
---

## What is asked?
- As `plans/features-merged.md`: steps the architect wrote from the census of the site's calendars and the Workspace's (`workspace/calendars-merge-census.md`, `-2.md`). A step reads the census first. The stores, the forms, the rights and the sync stay apart.

## Which steps are there?
- CL1 (M) One walk of the site's repeat rule: `pg_calendar_event_recurrence_dates()` moves to `includes/fn/calendar.php` and the four copied blocks call it (`get_calendar()`, the room check, the RSS feed, the cart's check). With `pg_calendar_occurrence_window()` it corrects the occurrence's end in the cart's copy, the fault the census opened. The dates given are the same: a test runs old against new over a range of rules.
- CL2 (S) One "k-th date of a month" function for task series, personal plans and ERP's recurring expense; the script twin stays.
- CL3 (S) One pair of .ics escape and fold functions in `includes/fn/`, cleaning control characters and broken UTF-8 as the Workspace's does; the site event, booking and subscription writers call it.
- CL4 (S) One "whole weeks of a month" function that takes the week's first day, for the Work Calendar, My calendar, Sends and Data tables. The Workspace's week then starts on the language's first day, as the panel's.
- CL5 (M) after CL4: one server-drawn month grid for Sends' Calendar and a Data table's Calendar view.
- CL6 (M) after CL1 and CL5: the panel's Calendars screen on that grid: whole weeks, chips, "+N more". An event over several days stands on each of its days. The Workspace's look wins: it reads on a phone.
- CL7 (S) after CL6: the screen's phone form, and the dashboard's Calendars card on the same rows, an event over several days on each day.
- CL8 (M) after CL4: the site's calendars as a read-only layer on the Work Calendar and My calendar, off at first, offered to who may open that calendar in the panel; an event opens its panel screen.
- Kept: the classic calendar page of a published site draws as today; the date fields' library and the task page's day picker stay.

## Close-out
- With `plans/features-merged.md`.

Related: docs/memory/plans/features-merged.md, docs/memory/plans/features-merged-2.md
