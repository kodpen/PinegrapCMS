---
name: sql-unsigned-subtraction
description: Subtracting an INT UNSIGNED column (created_timestamp and the like) fails with error 1690 when the result is below zero, before GREATEST(0, …) sees it; the forms to write instead (#20994)
module: campaign_profile_flow
---

## Why does GREATEST(0, a - b) not protect a subtraction?
- With one unsigned operand the result is BIGINT UNSIGNED; below zero is error 1690 ("BIGINT UNSIGNED value is out of range"), on MySQL 8.0.46 and MariaDB 10.11 alike, before `GREATEST` is read. A SELECT fails too, not only a write; `column - 1` on a count of 0 as well.

## What is written instead?
- Two values: `GREATEST(a, b) - b`. It never goes below zero and gives the same figure for every other row.
- A count: `IF(n > 0, n - 1, 0)`. Mixed columns: `CAST(a AS SIGNED) - CAST(b AS SIGNED)`.
- "Older than N seconds": `t < UNIX_TIMESTAMP() - N`; when a time ahead of the clock must match too, `t NOT BETWEEN UNIX_TIMESTAMP() - N AND UNIX_TIMESTAMP()`.
- A value PHP quotes (`'123' - column`) is a floating number and does not fail; signed and DECIMAL columns do not either.

## What did it break? (#20994)
- `pg_profile_flow_facts()`: an automatic campaign that starts a second before its `created_timestamp` (the second turned between PHP's clock and the database's) stopped the general job at `campaign_profile_switch` on every tick after the update; the profiles never became flows. Now `pg_profile_flow_ahead_sql()`.
- `ws_ai_quota_step_end()`: an attempt given back after an edit of the request had set the count to 0 ended the AI run.
- `who_is_online()` and `ws_touch_seen()`: a stored time ahead of the database's clock (the clock set back) failed the write of who is online; in the Workspace the request ended with it. Such a time is now written over.

## How is the tree searched for the form?
- The unsigned columns come from `information_schema.columns` of an installed site; each PHP line with an SQL word is read for ` - ` beside one of those names, before a placeholder, and before an SQL function (`- COALESCE(`, `- LEAST(`), then judged by hand: guard in the WHERE, a CAST, a signed column.
- `tests/sql_unsigned_subtraction_test.php` refuses `UNIX_TIMESTAMP(…) - column` anywhere under `pinegrap/`; other forms are not caught.
