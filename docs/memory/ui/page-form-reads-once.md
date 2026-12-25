---
name: page-form-reads-once
description: Create Page and Edit Page draw the settings of every page type: the calendars' ticks and the contact group lists are read once, not once a calendar and three times a group
module: forms
---

## What does the page form read for calendars and contact groups?
- `pg_page_form_type_fields()` (`includes/forms/page_form.php`) prints the settings of every page type, hidden or not, so Create Page and any page's properties draw the calendar boxes and three contact group lists.
