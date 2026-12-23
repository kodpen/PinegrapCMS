---
name: event-form-without-calendar
description: Create and Edit Calendar Event when the person has no calendar to post to: the empty state in place of the form, who is offered Create Calendar, what a refused save keeps
---

## What does Create Calendar Event show with no calendar to post to?
- An empty state in place of the form, and no Save button: `pg_calendar_event_form_no_calendar_screen()` (`includes/forms/calendar_event_form.php`). An event needs a calendar, so the form could not be saved. Before (#18287) the required list was an empty box under "Select All" without a word.

## Who is offered Create Calendar?
- Roles above User (`role < 3`), as `add_calendar.php` refuses a User. They may post to every calendar, so an empty list means the site has none: "No calendar yet".
- A User reads "No calendar is open to you" and to ask a manager, no link. The text is true both on a site with no calendar and where the calendars are not theirs.
- A User with no calendar assigned at all does not reach the form: `validate_calendars_access()` refuses first. The text is for assignments whose calendar is gone.

## When is the form drawn without a calendar all the same?
- On Edit Calendar Event, and on the create screen after a refused save (`check_form_errors()`: the calendar was deleted while the form was open). The form holds the event or what was typed.
- `pg_calendar_event_form_no_calendar_list()` then stands in place of the list; its Create Calendar link opens a new tab. Save after that is refused once more, keeps every value and lists the new calendar to tick.
- The refusal is `pg_calendar_event_form_calendar_error()`: "There is no calendar to post to yet." instead of "Please select at least one calendar." A refused save writes nothing, so the stored event and its calendar links stay.

Related: docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/calendar-event-form-day-and-dates.md
