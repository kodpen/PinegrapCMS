---
name: date-column-empty-comparison
description: Why DATE columns (ship_date, expiration_date, arrival_date) must be compared to '0000-00-00' and never to '', and what happens under strict mode and PHP 8.1.
---

## What is the "empty" value of a DATE column?
- Columns such as `ship_tos.ship_date`, `gift_cards.expiration_date`, `arrival_date` are `DATE NOT NULL DEFAULT '0000-00-00'`. Empty = the zero date, NOT an empty string.

## Which comparison is safe?
```sql
AND ship_date != ''            -- WRONG: MySQL 8: "Incorrect DATE value: ''"
AND ship_date != '0000-00-00'  -- RIGHT: the pattern used across the codebase
```
- Comparing to the zero date (`= '0000-00-00'`) is fine (works in 17 places). Only `''` is the problem.

## What happens with `''`?
- MySQL 8 refuses it in a SELECT too (error 1525), whatever `sql_mode` says, also on an empty table; 5.7 and MariaDB find no row. (confirmed 2, 2027-01-01) A raw `mysqli_query()` then returns `false` (since 2026-09-12; before that, PHP 8.1's default `mysqli_sql_exception` threw and the page 500'd).
- Code that reads that `false` as "no row" lets the row vanish silently and renders the screen with missing data; through a helper (`db()`, `db_value()`) the request ends with "Query failed." (`db-helpers-and-error-contract.md`).
- It hit two places in cancellation (`process_order_cancellation()` shipping check, order_view `can_cancel` flag); neither fired earlier only because cancellation was broken.

## And a day that is not in the calendar?
- The same on MySQL 8: `issue_date >= '2026-02-31'`, `'2026-02'` and `'abc'` end the query. A date from an address or a form is checked with `checkdate()` before it is compared, not by its shape alone (`erp_accountant_period()` and `pg_currency_rate()` were); `pg_date_input_iso()` does it for a typed one.

Related: docs/memory/data/sql-silent-wrong-results.md, docs/memory/data/db-helpers-and-error-contract.md
