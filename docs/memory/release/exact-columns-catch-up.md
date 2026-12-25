---
name: exact-columns-catch-up
description: The update step that gives the columns of pg_exact_columns() their character set and comparison back on a site installed, restored or moved before the installer kept them
module: exact_columns
---

## Which step puts the exact columns of an earlier site right?
One step of the open version reads `pg_exact_columns()` and changes the listed columns that differ, on tables and columns that exist. A column that is right already is not touched.
