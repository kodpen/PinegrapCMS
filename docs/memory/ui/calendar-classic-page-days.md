---
name: calendar-classic-page-days
description: The site's classic calendar page (month table, week list): on which days an event of several days stands, where its hour is written, what the upcoming list and the calendar widget keep
module: calendar
---

## On which days does the classic calendar page draw an event?
- On each of its days, in the month's table, in the list a phone gets of the month and in the week; one that began before the month or week shown stands there from the first day drawn, one that ends after it to the last. The days of the neighbour months stay empty cells.
- Architect (2026-12-24, #19561). Before, it stood on its first day only, and one that began the month or week before was not there at all: a festival of ten days looked over after its first.
- The days are counted where the Calendars screen counts them: `pg_calendar_occurrence_last_day()` and `pg_calendar_occurrences_by_day()` (`includes/fn/calendar_month.php`). An event with hours that ends at 00:00 does not take that day. Each date of a repeating event has its own days; a removed date has none.

## Can one event stand twice on a day?
- One date of it never does, also when the event is in two of the page's calendars. Two dates of a repeating event that overlap (every week, ten days long) both stand there: each has its own page and its own places, and the Calendars screen draws both.

## What is written under the name?
- In the month's table the hour is on the first day only, as on the Calendars screen: "09:00" on a later day would say that it begins then. The lists write the whole date range under each day.

## What does it cost?
- An event's details are read once a view, not once a day (`$event_detail` in `get_calendar()`): the queries are the same for an event of one day and of thirty.

## What stays as it was?
- The upcoming list names an event once, under the day it begins (`calendar-upcoming-running-events.md`).
- The rows handed to the calendar system widget (`$return = 'array'`): it finds the later days itself (`calendar-phone-and-card.md`).
- The classic page has a month, a week and an upcoming list; it has no view of one day.

Tests: `tests/calendar_classic_page_days_test.php`.

Related: docs/memory/ui/site-calendar-view-hunt.md, docs/memory/ui/calendar-month-screen.md, docs/memory/ui/calendar-classic-card-days.md
