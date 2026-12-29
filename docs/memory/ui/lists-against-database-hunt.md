---
name: lists-against-database-hunt
description: Bug hunt of every panel list held against the database by a program (2026-12-29): filter, sort, count, page, totals, export; how it was walked, what was fixed, what read clean, what was left
module: list_table
---

## How was the walk done?
- Each list was filled with about 200 rows on a sandbox (every status, empty values, apostrophe, percent sign, underscore, Turkish letters, the first and last minute of a day and a month, equal sort values, two currencies, a deleted parent), then a program read each screen's own filters and sort headings and held the rows, the count, the totals and the export against SQL written from the label.
