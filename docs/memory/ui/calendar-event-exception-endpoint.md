---
name: calendar-event-exception-endpoint
description: update_calendar_event_exception.php (Remove / Unremove a repeating event's instance): parameter check, instance range, no second row; the panel month box that holds the hidden "Removed:" label
module: calendar
---

## What does the endpoint accept?
- `action` create or delete, `calendar_event_id` (from 1) and `recurrence_number` (from 0), each one string of digits: `pg_calendar_event_exception_request($_GET)` in `includes/fn/calendar.php`, null otherwise. Null, an unknown event or an instance the event does not have (`pg_calendar_event_exception_number_ok()`: the event repeats and the number is 0 to its stored repeat count) answer `output_error('Record not found.')`.
- Before (#5576) a link without `calendar_event_id` logged "Undefined array key" and returned a blank page, `action=bogus` a blank page, and `recurrence_number=99` on a 3-repeat event was stored.

## Can the same instance be removed twice?
- No: `pg_calendar_event_date_remove()` (`includes/fn/calendar_event_remove.php`), which Remove and "Close this day" share, looks for the pair first and writes under a named lock (confirmed 1, 2026-12-25). The table has no unique key on it (a schema change would be an owner decision), so a reload or a double click wrote a second row. While the lock is held for ten seconds Remove answers "Try again in a moment".

## What does Remove ask when the date has reserved places?
- The link (GET) answers a screen "Remove this date?" and removes nothing: event, date, how many places are reserved, the switch "Notify the people who reserved" (off), "Cancel" and "Remove" (`pg_calendar_event_notice_remove_question()`). "Remove" posts to the same address (#18720, `commerce/event-changed-notice.md`). All dates of a day at once: `commerce/calendar-close-a-day.md`. A date nobody reserved is removed by the link at once.

## What does Unremove ask when people had reserved the date?
- The link (GET) answers "Put this date back?" with the same switch, after the location check, and "Unremove" posts to the same address (#19598, `commerce/event-date-back-notice.md`). A date with nobody to tell is put back by the link at once; one that is back already only redirects.

## Why is the panel's month box positioned?
- A removed instance is drawn struck through after a `.visually-hidden` "Removed: " (`get_calendar()`, monthly and weekly). That label is `position: absolute`, and the month scrolls sideways inside `div.monthly` (overflow auto) on a phone.
- With the box static the label's containing block was the outer card, so it stood at its place in the wide grid outside the box: on a 390 px screen the page was 826 px wide (#9035). The panel's box now has `position-relative`; the site's markup is unchanged (`tests/calendar_panel_view_test.php`).

Tests: `tests/calendar_event_exception_test.php`, `tests/calendar_event_told_test.php`.
