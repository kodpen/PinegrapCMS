---
name: list-table-zero-date-cursor
description: Why the list table driver asks NULL of a sort value with <=> and never with IS NULL: MariaDB's IS NULL is true for a zero date, and the next batch repeated its rows
module: list_table
---

## Why did a list sorted by an empty date repeat its rows?
- MariaDB answers `IS NULL` with true in a WHERE for `0000-00-00` in a NOT NULL DATE or DATETIME column (its SELECT list answers false), and `pg_list_table_keyset_where()` asked `< ? OR … IS NULL`. Sorted descending, once the cursor stood on an empty date every next batch held the same rows, without end, and the other empty ones were never shown (#21197, PR #21198).
- MySQL 8.4 does the same outside an OR: a joined table's NOT NULL date sorted descending repeated its rows where nothing was joined. No list sorts by one.
- `sql_mode` and `sql_auto_is_null` change nothing here; a TIMESTAMP and a nullable date column never had it.

## What does the driver ask now?
- `expr <=> NULL`, true for a real NULL only, in both the "after" and the "equal" part. `IS NOT NULL` (ascending) is right on both servers.
- The order is as before: an empty date is the lowest value, last in a descending list.
- It costs nothing: the same index range as `IS NULL` and the same time on 100,000 rows (MariaDB 10.11, MySQL 8.4).
- A sort expression needs no `CAST(… AS CHAR)` for an empty date.

## Which lists had it?
- Gift Cards and Key Codes (Expiration Date), Commission Profiles (Start Date): the driver's lists that sort by a NOT NULL date column. The other lists sort by whole numbers (Unix seconds) or a text made of the date.
- Delivery Notes (Date, Shipment Date), paged since. Not the ERP lists printed whole, nor the file and page picker (`pg_picker_keyset_where()`: its nullable columns are numbers and text).

## How is it tested?
- SQLite has no `<=>`: a test that runs the driver's SQL on SQLite replaces ` <=> NULL` with ` IS NULL` (`tests/helpers/contacts_list_batches_run.php`).
- `tests/list_table_zero_date_test.php`: the condition, and 400 rows with 250 empty dates walked in both directions on the sandbox's server when it runs (`php -d mysqli.default_socket=<socket>` asks another one). CI has no database, so there only the condition is checked.

Related: docs/memory/ui/list-table-driver.md, docs/memory/data/date-column-empty-comparison.md
