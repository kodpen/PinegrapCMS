---
name: workspace-site-calendars-layer
description: The site's calendars as a read-only layer on the Work Calendar and My calendar (CL8): the "Site calendars" switch, who sees which calendar, how an event is laid on its days, what never carries it
module: calendar
---

## What does the layer show?
- "Site calendars" on the Work Calendar is the fourth pressed segment beside Tasks, Conversations and Plan items (on a phone in the box "Filter" opens). On My calendar it is a switch at the bar's end, under 768 px on a line of its own below the bar.
- Off at first. The choice is kept per browser for both screens (localStorage `pg.ws.siteCalendars`); the events are read only while it is on.
- Site events are teal with a globe, named by their calendars and "Unpublished" where they are. One in two calendars stands once. The Work Calendar's person and department filters leave them; "Plan items" off does not hide them.
- A click opens `edit_calendar_event.php` on that date (`recurrence_number`). Never dragged, no "Move to…".

## Who sees which calendar?
- The server decides: `ws_site_calendars_reach()` gives roles 0 to 2 every calendar, a role 3 user with Calendars those in `users_calendars_xref`, anybody else (a guest, Calendars switched off in Site Settings) none. With none the switch is not drawn (`ws_site_calendars_switch()` answers null).
- A user who may not publish events sees a published event without a link: its screen refuses them, and the panel's calendar does not link it either.

## How is an event laid on the days?
- `ws_site_calendar_place()` (pure): each date of a repeating event from `pg_calendar_event_recurrence_dates()`, less the removed ones, and every day of an event over several days. One that ends at midnight draws nothing on the next day.
- Site times are clock times (DATETIME), the Workspace's are moments: the hours are taken from the stored text, never through a timestamp, so an hour a clock change skips stays as written.

## How is it read, and what never carries it?
- Action `ws_site_calendars` (`calendar` = work or my, then the screen's own fields) answers what `ws_calendar` or `ws_my_calendar` answers, with the layer on it. Those two take `$site_calendars`, false by default, so no other reader gets a site event.
- No `ws_events` row is made: the calendar subscription and the writing to Google or Outlook never see one.

## Where is it built?
- `includes/workspace/site_calendars.php`, `startCalendar()` in `assets/js/workspace.js`, `assets/js/workspace_my_calendar.js`; `tests/workspace_site_calendars_test.php`.

Related: docs/memory/workspace/workspace-my-calendar.md, docs/memory/workspace/workspace-calendar-cells.md, docs/memory/workspace/calendars-merge-census.md
