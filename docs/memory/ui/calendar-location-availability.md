---
name: calendar-location-availability
description: How check_calendar_event_location_availability() finds a room already booked, including recurring, overnight and multi-day events
module: calendar
---

## Where is a location's availability checked?
- `check_calendar_event_location_availability($location_id, $start, $end, $event_id)` in `includes/fn/calendar.php`. Callers: the event form (`includes/forms/calendar_event_form.php`), `update_calendar_event_exception.php` (unremoving an occurrence), the API calendars resource and a Workspace change that moves an event (`ws_change_calendar_event_room_refusal()`, below). It answers `'available'` or the id of the clashing event.
- Every event on the location is read (the edited one left out); a recurring event is expanded occurrence by occurrence (exceptions skipped) until an occurrence starts after the asked end.

## How long does one occurrence of a recurring event last?
- As long as the event itself: `pg_calendar_occurrence_window($occurrence_date, $start, $end)` starts the occurrence on its own date at the event's start time and ends it at the event's end time, as many calendar days later as the event's own end is after its start. The event page (`get_calendar_event()`) and the cart (`pg_calendar_event_repeat_left()`) take an occurrence's end from it too.
- The Unremove link checks the instance it brings back over the same window, `pg_calendar_event_exception_unremove_window()` (#13956; before, the end time on the start day, so an overnight instance never clashed). The event form's repeating check leaves out every removed instance of another repeating event, the first one included (`pg_calendar_event_form_booking_windows()`).
- Counted in days and clock time, not seconds, since the calendar events hunt: across a clock change a two-day all-day weekly event ended at 00:59 on a third day (on its page and in the room check), and an overnight event stored on the night of a change ended an hour early every later week.
- Before #4632 the end was the end time on the occurrence's start date, so a recurring overnight event (22:00 to 02:00) ended before it started and a multi-day one lasted only its first day: such events never blocked the room, and the location could be double-booked.
- Tests: `tests/calendar_occurrence_window_test.php`.

## How are a one-off event's times read?
- In PHP: `pg_calendar_single_event_conflicts($start, $end, $new_start, $new_end)` runs `strtotime()` on the stored DATETIME, like the new booking's times, and keeps the three overlap cases (back to back is free).
- Before the fix the query read `UNIX_TIMESTAMP(start_time)`. The MySQL session sits at the request day's fixed offset (`init.php`, `date('P')`), so in a daylight saving zone an event of the other season was an hour off: booked in winter, a summer 10:00-11:00 event blocked 11:00-12:00 and let 10:30 through.
- Tests: `tests/calendar_location_conflict_test.php`.

## Does a Workspace change check the rooms?
- Yes, since #13960: `ws_change_check()` (`includes/workspace/changes.php`, at proposal and at Apply) calls `ws_change_calendar_event_room_refusal()` when `ws_change_calendar_event_move()` says `start_time`/`end_time` change. As the API: a repeating event that books a room is refused (move it on its own screen); a one-off one is refused when a room it books is held at the new times.
- Before, a change moved an event onto a room another event held and both kept it. Tests: `tests/workspace_change_calendar_room_test.php`.
