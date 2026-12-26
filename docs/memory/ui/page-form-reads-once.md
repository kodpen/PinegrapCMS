---
name: page-form-reads-once
description: Create Page and Edit Page draw the settings of every page type: the calendars' ticks and the contact group lists are read once, not twice a calendar and three times a group
module: forms
---

## What does the page form read for calendars and contact groups?
- `pg_page_form_type_fields()` (`includes/forms/page_form.php`) prints the settings of every page type, the others hidden, so Create Page, the page properties and the designer's page type pane draw the calendar boxes and three contact group lists for any page.
- `pg_page_form_calendar_check_boxes()` reads the calendars once and what the page shows once for each of the two calendar page types.
- `pg_contact_group_choices()` (`includes/fn/forms.php`) reads the groups once and a User's own through `pg_contact_form_groups()` (`includes/forms/contact_form.php`, loaded for a User only); `select_contact_group()` takes them as its third argument. A form with several group lists reads them once and hands them over; a single list calls it as before.
- A group chosen now stays in its own list though the user has no right to it.

## What did it cost before?
- Two queries a calendar and three lists of the groups, a User's right asked in each. With 61 calendars and 61 groups (sandbox, third opening):

| Screen | Before | Now |
|---|---|---|
| Create Page, administrator | 188 | 66 |
| Create Page, User | 434 | 131 |
| Page properties, standard page, administrator | 203 | 81 |
| Page properties, standard page, User | 469 | 167 |

- With one of each: 68, 74, 84 and 109 before; 66, 71, 81 and 106 now.

## What still grows with the rows?
- A User's right on calendars: `validate_calendar_access()` (`includes/fn/auth.php`) is a query a calendar, now one for the two lists together. A calendar page asks again for the calendars it shows (`pg_page_form_type_groups()`).
- Nothing else: an administrator's count does not grow, and neither do the groups for a User.

Tests: `tests/page_form_reads_test.php`. Related: docs/memory/ui/edit-contact-query-count.md, docs/memory/ui/page-form-refused-save.md, docs/memory/ui/page-shared-form.md
