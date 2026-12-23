---
name: calendars-merge-census
description: MC4 census (2026-12-22), part 1: what the site's Calendars and events can do and what the Work Calendar and My calendar can, side by side: fields, repeats, rooms, views, rights, code
---

## Which decisions already keep them apart?
- Owner (2026-11-14): the calendar stays the Workspace's and My calendar is a screen of its own (`workflow/decisions-made-workspace-27.md`). A plan is never a `ws_events` row; one store, drawer or engine for plan items and plans waits for his yes (`workspace-plan-drawers-look.md`).
- Bookings bring no new calendar engine, leave the site's calendars alone and have no `ws_events` row (`commerce/bookings-decisions.md`, `workspace-bookings.md`).
- The Workspace shows the site's events as a read-only layer (`workspace-site-calendars-layer.md`); the site's side shows none of the Workspace's.

## What can the site's side do?
- Way in: Calendars in the main menu, then a calendar (`calendars.php`); on the site a page or widget.
- Event: name, short and full description, notes, start, end, All Day Event, show start and end time, calendars, Publish, Unpublish after N days, rooms (Event Locations) or a special location.
- Repeat: by day on chosen weekdays, week, month (same date or same weekday, "second Sunday"), year; "Up To" 1 to 999 times; no "every N", no end date. One date is removed or brought back, never changed alone.
- Only here: a room refused when taken; reservations through a product, places per series or date, a waiting list, tickets.
- Views: Monthly and Weekly (cards), on the site also Upcoming. Filters: calendar, Published. A day's number (month) or plus button (week) opens the full form. No drag, no list in the panel.
- Out: one event's .ics, the page's RSS feed. No reminder to staff, no Google or Outlook sync.
- Phone: a 745 px table scrolling sideways.
- Who: roles 0 to 2; a role 3 user with Calendars, on their own calendars.

## What can the Workspace's side do?
- Way in: Work Calendar and My calendar in the Workspace menu's Tools; My calendar also from the E-mails toolbar.
- Plan item (`ws_events`): kind (Meeting, Customer visit, Leave, Holiday, Other), title, days, All day, times, Who (people, department, company), note, customer, meeting link and note. Repeat: yearly only, for holidays.
- Plan (`ws_personal_plans`): title, days, times, note, reminder, who can see, customer, roadmap. Repeat: every N days, weeks, months or years, ending never, on a day or after 1 to 999 times; "This one" or "This and the following".
- Both screens also draw tasks with their coming copies, the reader's bookings and own iCal layer; the Work Calendar adds conversations and figures.
- Views: Work Calendar month only, no drag (`workspace-personal-calendar-rules.md`); My calendar Month, Week with hours, List, drag, "Move to…", Undo.
- Filters: Work Calendar person, department, priority, status and what it shows; My calendar none.
- Out and in: iCal subscription, writing to Google or Outlook, moves of tasks read back. No rooms; nobody accepts or declines on either side.
- Phone: bars or a day's list, never a sideways table. A failed load says so and keeps the month shown.
- Who: team members, no guest; plan items for others by lead or settings right, a plan by its owner.

## How are the times kept?
- Site: `calendar_events` holds the site's clock time (DATETIME), an all-day end at 23:59. Workspace: moments (INT); a plan item's whole day ends 23:59:59, a plan's at the next midnight. No event has its own zone.

## What builds each side?
- Site: 12 tables; `includes/fn/calendar.php` (33 functions, 2,714 lines; `get_calendar()` alone 1,172), `calendar_writes.php` (9), the three forms (27, 1,713 lines), two widget modules (10), the API (59, 1,799 lines).
- Workspace: `calendar.php` (8, 677), `my_calendar.php` (12, 588), `schedule.php` (30, 1,496, the Planning Board too), three plan files (69, 2,402); in JavaScript `startCalendar()` (819 lines), its cells (289), My calendar's four files (2,279).

Related: docs/memory/workspace/calendars-merge-census-2.md
