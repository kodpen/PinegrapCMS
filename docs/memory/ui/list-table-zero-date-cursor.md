---
name: list-table-zero-date-cursor
description: Why the list table driver asks NULL of a sort value with <=> and never with IS NULL: MariaDB's IS NULL is true for a zero date, and the next batch repeated its rows
module: list_table
---

## Why did a list sorted by an empty date repeat its rows?
- MariaDB answers `IS NULL` with true for `0000-00-00` in a NOT NULL date column, and `pg_list_table_keyset_where()` asked `< ? OR … IS NULL`: once the cursor stood on an empty date, every next batch held the same rows.
