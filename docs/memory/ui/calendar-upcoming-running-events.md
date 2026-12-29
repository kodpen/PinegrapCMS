---
name: calendar-upcoming-running-events
description: When an event leaves a calendar's upcoming list and its RSS feed: at its end, not at the end of its first day; how a running event's dates read; events with no end
module: calendar
---

## When does an event leave the upcoming list?
- When its occurrence has ended: `pg_calendar_occurrence_ended()` (`includes/fn/calendar.php`, pure), whose end is `pg_calendar_occurrence_window()`'s. The upcoming view of `get_calendar()` (the calendar page and the Calendar View widget), the page's RSS feed and `pg_calendar_event_repeat_left()` ask it; `GET /calendars/events?upcoming=1` compares the same end in SQL (the later of `start_time` and `end_time` not before now).
- Before, the list and the feed kept what began today or later: an event of several days, or one past midnight, was gone while its page still sold places, and one that ended this morning stayed until midnight.
- "Now" is the site's time zone, as the stored times are.

## What about an event with no end?
- The event form always asks for an end after the start; a new event a Workspace card sends without one gets an hour (`workspace/assistant-agenda-cards-hunt.md`).
- Only an old row has none. Its end is its start, so it leaves the list once it begins. The API agrees, and so does Publish when it asks whether the site has an event to come (`pg_design_template_events_site_has_upcoming()`); both left out a row whose `end_time` is `0000-00-00 00:00:00` also before the event began. Show End Time switched off hides the end, it does not remove it.
- `pg_calendar_occurrence_window()` answers an empty end (`''`) as a zero date: the end is the start (#21362). Before, it was counted to today, so its test went red for good on 1 January 2027. No caller passes `''`: the column is NOT NULL and the form asks for an end.

## How does a running event read on the list?
- The order and the day headings stay by start, so it stands first, under the day it began. One that began on an earlier day also prints its whole date range (`date_and_time_range`), the words the panel's week list gives an event of several days.
- It takes one of the places of the "number of upcoming events"; the feed keeps its first 50.

- A day of another year is headed with its year ("Thursday, June 10, 2027"), one of this year without: `pg_calendar_upcoming_day()` (#20278). Order and punctuation are the page language's (`pg_date_reader_order()`): "Dienstag, 5. Januar 2027" on a month-first site (#23380). Before, a tour sold a year ahead read like one of this June.

## What do the calendar widgets print when an event hides its start or end time?
- As the classic pages (`get_time_range()`): start only, "ends at …", or no time; the date stays (`_pg_sw_time_range()`, `_pg_sw_date_range()`, #23525). The calendar file, structured data and a date format with time letters keep the real times.

## What does the API count that the list does not?
- Every repeating event, also one whose last repeat is over: the API lists events, the list occurrences.

Tests: `tests/calendar_upcoming_running_test.php`.

Related: docs/memory/ui/calendar-month-screen.md, docs/memory/ui/site-calendar-view-hunt.md, docs/memory/designer/widget-lists-calendar.md
