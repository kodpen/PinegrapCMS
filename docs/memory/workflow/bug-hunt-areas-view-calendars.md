---
name: bug-hunt-areas-view-calendars
description: Bug hunt of Calendars > All calendars (view_calendars.php, 2026-12-09): who sees which calendar, empty list, escaping, phone look read clean; the heading's text fixed; what was left
---

## What was read?
- `view_calendars.php` and its links: the name opens `calendars.php?calendar_id=<id>`, Create opens `add_calendar.php`; `validate_calendars_access()` and `validate_calendar_access()` in `includes/fn/auth.php`; `edit_calendar.php`'s gate.
- On a sandbox at 1440 and 390 px: an administrator (every calendar, Create shown), a User (role 3) with Manage Calendars and one calendar given (that one row, no Create), no calendar at all ("No records found."), a 100-character name with `<b>`, `&` and quotes (printed as text), a modifier the database no longer knows (time only).

## What was fixed?
- The heading's description read "All calendars that I can add events too.": now "The calendars you can add events to." (Turkish and German added with `tools/tr_add.php`).

## What was read clean?
- Who sees what: role 0 to 2 every calendar; role 3 only the calendars in `users_calendars_xref`, and the screen refuses one with none (Access denied, as the main menu hides the entry).
- Create is shown to role 0 to 2 only, as `add_calendar.php` refuses role 3.
- Order: Last Modified newest first by default; the toolbar sort and a heading click agree (`ui/list-table-settings-lists.md`). No horizontal scroll at 390 px, no PHP notice, no console error.

## What was left, and why?
- The list shows no event counts (events, upcoming, repeating, in the bin): none was ever drawn, so adding them is a feature, not a fault.
- A role 3 user given a calendar may rename or delete it (`edit_calendar.php` has no role gate): the API does the same on purpose (`api/api-calendar-writes.md`), so it is the product's rule.
- No calendar screen asks whether Calendars is switched on (`CALENDARS`): the menu hides the entry; the screens open by address, like the other modules' screens.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/list-table-settings-lists.md
