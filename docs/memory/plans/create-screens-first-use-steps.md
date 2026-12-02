---
name: create-screens-first-use-steps
description: Steps CE1 (the panel's calendar and the event form) and FD1 (the Forms screen's Create menu) of the plan create-screens-first-use: what each does, its tests and its screen check
---

## CE1: what does the calendar grid do?
- In the panel's calendar (`calendars.php`, drawn by `get_calendar()` in `includes/fn/calendar.php`), month and week views: the day number is a link for a person who may add an event, to `add_calendar_event.php?date=YYYY-MM-DD` with the viewed calendar's `calendar_id` as the "Create Calendar Event" button carries it. Its accessible name is "Create an event on {date}" in the site's date order. Never on a site page's calendar.
- `add_calendar_event.php` reads `date` (a real ISO day, else ignored) on the first visit: the event starts 09:00 and ends 10:00 that day; today keeps the next half hour (`ui/calendar-event-shared-form.md`). One pure function gives the two times; red first.
- The mark: the `*` keeps its place and gets the title and the hidden text "Not published"; when a shown event carries it, one line under the grid reads "* Not published". The Status filter's option loses its own `*`.

## CE1: what does the event form do?
- `includes/forms/calendar_event_form.php` (add and edit): "Post to any of my Calendars" carries the required mark, and a save without a calendar marks that list, not only the top of the page.
- The start and end boxes stay inside their cards at every width.
- The notes label becomes "Notes shown on the event's page", with the Turkish through `tools/tr_add.php`.

## CE1: tests and screen check
- The day link's address by view, calendar and right; the `date` reader (valid, invalid, today); the legend only when an unpublished event is shown.
- Sandbox: a day clicked in month and week view, the form's dates, a save without a calendar, an unpublished and a published event; 1,440 and 390 px, light and dark; a site calendar page unchanged.
- Memory: `ui/calendar-event-shared-form.md` gains the `date` rule; a file under `ui/` for the grid.

## FD1: what does the Forms screen do?
- `view_submitted_forms.php`: "Create" opens a menu of two rows. "New form", for a person who may open the designer: the designer's target window, as Pages › "Add Page" opens it (`pg_designer_target_modal()`); the new page's tab starts with the Form block placed (a start value `pg_designer_start_action()` reads). "Add a submission": today's `add_submitted_form.php`, keeping the picked form's `page_id`. A person who may not open the designer keeps the single button, renamed "Add a submission".
- A site with no form at all: the list's empty place says "No form yet." with the "New form" button, by the same right.
- `add_submitted_form.php`: the picker leaves out the forms whose page is in the Recycle Bin (the `binned` rows of `pg_submitted_form_list_custom_forms()`); a `page_id` of a binned form is refused with "This form is in the Recycle Bin. Restore its page first." The Forms screen's own filter is not changed.
- Headings: "Add Submitted Form" becomes "Add a submission" on the screen, its breadcrumb and its Turkish.

## FD1: tests and screen check
- Which rows the menu holds by role; the picker's options with and without binned forms; the refusal for a binned `page_id`; the empty place's button by right.
- Sandbox: "New form" from the menu up to the designer with the Form block placed, published, one submission sent and listed; "Add a submission" for a live form; an account that may not design; 1,440 and 390 px, light and dark.
- Memory: a file under `ui/` for the menu and the picker's rule; `designer/` for the start value.

Related: docs/memory/plans/create-screens-first-use.md, docs/memory/ui/calendar-event-shared-form.md, docs/memory/ui/submitted-form-shared-form.md, docs/memory/designer/custom-form-settings-shortcut.md
