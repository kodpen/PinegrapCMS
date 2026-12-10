---
name: bug-hunt-areas-calendar-form
description: Bug hunt of the calendar create and edit screens (2026-12-10): the delete of a user-role account's last calendar fixed, what was read clean
---

## What was the area?
- Create Calendar and Edit Calendar Properties (`add_calendar.php`, `edit_calendar.php`) with their shared form `includes/forms/calendar_form.php` (the Options card, the Summary, the save bar, the name check) and the writes they call in `includes/fn/calendar_writes.php`.

## What did it fix?
- A user-role (3) account with Manage Calendars that deleted the last calendar assigned to it saw "Access denied … you do not have access to at least one calendar" right after the delete: the screen sent it to the calendar list, which refuses such an account.
- The delete now asks `validate_calendars_access($user, true)` and sends a user left without a calendar to the welcome screen with the "Calendar was deleted successfully" notice; everyone else still returns to the list. Test in `tests/calendar_form_test.php`.

## What was read clean?
- The name: trimmed by liveform, required, at most 100 characters counted with `mb_strlen()` (`calendars.name` varchar(100)), unique with the own row skipped on edit; a refused save keeps the typed name (`prefill()`).
- Delete: only while the calendar holds no event, with `formnovalidate`, asked in the panel's dialog (`pgConfirmClick()` sends the button again, so `submit_delete` arrives); it clears every table holding a calendar id (`users_calendars_xref`, the two view xrefs, the event xref). Every event delete also clears its xref rows, so the event count does not keep a deleted event.
- The edit screen's 404 for a missing id, the access check, the Summary's event count and last change, the notices on the screens each save returns to.

Related: docs/memory/api/api-calendar-writes.md, docs/memory/workflow/bug-hunt-areas-calendar-event-form.md
