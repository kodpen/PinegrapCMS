---
name: date-field-site-order
description: Where a date field learns whether the day or the month comes first: the settings on the tag of pg_datetime.js carry the site's order, so no screen can forget it
module: core
---

## Where does a date field get the site's order?
- From the tag of `assets/js/pg_datetime.js` itself (`data-pg-calendar`, `pg_calendar_settings()`), which `pg_fields_script()` and the site loader print. A screen that prints the field script without `get_date_picker_format()` reads and writes in the site's order too.
