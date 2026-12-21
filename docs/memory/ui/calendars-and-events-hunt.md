---
name: calendars-and-events-hunt
description: Bug hunt of calendars and calendar events (2026-12-21): removed repeats kept on save, the room check, the weekly view's links, the dashboard card; what read clean
module: calendar
---

## What was the area?
- The panel's calendar list (`view_calendars.php`, `calendars.php`), Create and Edit Calendar Event (`includes/forms/calendar_event_form.php`), the Remove / Unremove link, the dashboard's Calendars card, the site's month, week and upcoming views, the event page, its .ics and the RSS feed. Bookings were out (hunted 2026-12-19).

## When does Edit Calendar Event clear an event's removed repeats?
- Only when the first day or the repeat pattern changes: `pg_calendar_event_exceptions_moved()` (`includes/fn/calendar.php`, pure, `tests/calendar_event_exception_test.php`) compares the start's date as text, the repeat type, the month type (monthly) and the weekdays (daily). A new clock time or end keeps them.
- Before, the screen compared `UNIX_TIMESTAMP(start_time)` with PHP's `strtotime()`: the database session runs at the fixed offset of today (`init.php`, `SET time_zone`), PHP in the site's zone, so on a site with daylight saving every save of an event on the other side of the change (a July class saved in December) brought back all its removed repeats, nothing changed. A clock-time change did the same, and a new repeat type kept them on other days.

## Does the room check know?
- Yes: `pg_calendar_event_form_exceptions_cleared()` (calendar_event_form.php) is the one decision; the edit save deletes on it, and the repeating room check then checks every instance. Before, it skipped the removed numbers that the save deleted right after, so those days took place with their room booked twice.

## Which occurrence do the panel's links open?
- Every view links `&recurrence_number=N` through `pg_calendar_occurrence_query()`. The panel's Weekly view added it only on the site, so Edit Calendar Event opened the first occurrence and showed and saved its Remaining Spots (`tests/calendar_panel_view_test.php`).
- The dashboard's Calendars card leaves removed repeats out (`pg_dashboard_v2_calendar_shown()`; `get_calendar()` with a user returns them for the strike-through) and its items open their occurrence (`pg_dashboard_v2_calendar_event_url()`); `tests/dashboard_calendars_card_test.php`.

## What read clean?
- The form's checks (end before start, all day dates, repeat count and types, whole numbers, lengths, calendars), its single-event and repeating room checks otherwise, the add and edit writes, delete with its rows.
- The site's views on a sandbox: a removed repeat is left out of month, week and upcoming lists, its event page answers not found, the .ics carries its EXDATE; a repeat past the series answers not found.
- The Remove / Unremove endpoint's rights and range, the calendar list's rights.

## What was left?
- Remove / Unremove are GET links: the page cache keeps the old calendar until its TTL (`platform/page-cache-invalidation.md`, legacy GET writes).
- The auto-unpublish job adds `unpublish_days * 86400` seconds, an hour off across a clock change.
- The API clears removed repeats on any time change (`api/api-calendar-event-move.md`).

Related: docs/memory/ui/site-calendar-view-hunt.md, docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-event-exception-endpoint.md
