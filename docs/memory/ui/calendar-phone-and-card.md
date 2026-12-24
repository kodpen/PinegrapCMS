---
name: calendar-phone-and-card
description: The Calendars screen's month on a phone (one column of the days that hold an event) and the dashboard's Calendars card, an event over several days on each of its days; what the site's rows keep
module: calendar_month
---

## How does the Calendars screen's month read on a phone?
- Below 768 px it is one column, as the Sends calendar's: the days of the month that hold an event, and today, each named in full. The days of the neighbour months and the empty days are not drawn there; an event on an empty day starts from Create Calendar Event.
- The words stay: the Work Calendar draws a phone's chips as bare bars and lists the chosen day beside them; this screen has no such list, so a chip keeps its clock and its whole name, on two lines when it is long.
- A chip is a 40 px row that opens the event; the button that removes or brings back a date is 40 × 40 px at its end (`--pg-icon-button-touch`), always shown. Before, it was 12 × 15 px beside the link, and the seven days stood in a box that scrolled sideways.
- A month with no event on its own days says "No events this month." there (`.pg-calmonth-none`); from 768 px up the empty grid says it.
- The rules are CSS alone, the `.pg-calmonth` block of `backend.src.css`; the HTML is one for every width.

## On which days does the dashboard's Calendars card mark an event?
- On each of its days, as the screen does, also one that began before the card's first week. Before, on its first day only.
- `pg_dashboard_v2_calendar_occurrences()` keeps each occurrence once (a month's rows hold whole weeks, so two months share days), `pg_dashboard_v2_calendar_counts()` counts the days, both pure.
- The three events under the days are still those yet to start: one already running is marked on its days and not listed, so a long exhibition does not hold a place for weeks.

## Which rows does get_calendar() hand back as an array?
- With a panel user (the card): the screen's rows, whole weeks, `event_end_date` the last day the occurrence stands on.
- Without one (the calendar system widget of the site): as before, the month's own days, an event on its first day and `event_end_date` that same day. The widget finds the later days itself (`pg_sw_calendar_view_occurrences()`).
- The classic dashboard's small table (`widget_20.php`) marks an event on each of its days too: `calendar-classic-card-days.md`.

Tests: `tests/calendar_month_test.php`, `tests/dashboard_calendars_card_test.php`.

Related: docs/memory/ui/calendar-month-screen.md, docs/memory/ui/calendar-grid.md, docs/memory/ui/dashboard-v2-security-team-cards.md
