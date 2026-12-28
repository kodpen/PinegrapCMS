---
name: calendars-shared-parts-hunt
description: Bug hunt of what the calendars share (2026-12-28): the repeat rule, the .ics text, the weeks of a month and the month grid, in the panel, the Workspace, the site's widget, bookings and feeds
module: calendar, calendar_grid, calendar_month
---

## What was the area?
- What the calendars share since plan `features-merged-3`: one repeat rule, one text of an .ics file, one "weeks of a month", one month grid, and the screens, feeds and files that use them.

## What was fixed (#22477)?
- The event page's .ics: a daily repeat on chosen weekdays whose first date is on another weekday named a rule that left its own first date out (`commerce/calendar-event-ics.md`).
- A person's own iCal calendar: `FREQ=DAILY;BYDAY=MO,TU,WE,TH,FR` was not read (`workspace/workspace-personal-ical-days.md`), and a rule whose UNTIL is a day lost its last date (`workspace/calendar-feed-hunt.md`).
- My calendar: a monthly plan on the 31st moved a day back lost its last time (`workspace/workspace-my-calendar-move.md`).

## What read clean?
- The site events' repeat: the walk, the function for one date and the check-in's count by day agree on the 29th to 31st, the fifth weekday, New Year and removed dates.
- The month grid and its weeks from Sunday or Monday, days with more events than they hold, events over several days or over midnight, in the Calendars screen, the Work Calendar, My calendar (month, week, list, phone), the sends' calendar, the site's widget and the dashboard card.
- Folding and escaping of every .ics writer: event page, series tickets, bookings, the Workspace feed. A yearly plan item is always a whole day, so the feed's UTC times never repeat.

## What was left?
- #22494: "This and the following" on a short month's last day starts the rest of a 31st series on the 28th; a plan has no column for its day of the month (needs a decision).
