---
name: bug-hunt-areas-form-list-view-editor
description: Bug hunt of the Edit Form List View screen (2026-12-06): what was read, the three faults fixed (date filter values, Expand by Default, result limits) and what was left
---

## Which area was hunted?
- `edit_form_list_view.php`: its fields, the order-by and filter rows it saves, the variables card, search, browse and paging settings, and in `get_form_list_view.php` / `get_page.php` only how they read what it saves. The viewer filter is set in the page properties, not on this screen.

## What was fixed?
- A filter value on a date, date and time or time field was split as a whole date: `2026` for "contains" was stored as `0000-00-2026` and reopened as `//2026` (`ui/form-list-view-field-columns.md`).
- Expand by Default (Enable Browse) could name a field whose browse box was not ticked; the list then expanded nothing. Picking ticks the box, the save drops an unticked pick.
- Maximum Number of Results and Per Page took a minus sign and the unsigned columns stored `-5` as no limit; the save now refuses anything but a whole number from 0.

## What was read clean?
- The order-by and filter field checks (`pg_form_list_view_field_allowed()`), the order type pick lists, the escape of the JavaScript filter and field arrays, the variables card and its insert script, the collection B fields, the browse field rows and their Columns default, the token and the access checks.

## What was left, and why?
- A refused save goes back to the screen and loses what was typed (the screen keeps no posted values); only a crafted or script-less post reaches it.
- Browse Columns above 255 is clipped by the TINYINT column; the list divides the choices again, so nothing shows wrong.
- A filter row with an operator but no field is saved and skipped by the list; harmless.
