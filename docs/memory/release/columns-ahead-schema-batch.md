---
name: columns-ahead-schema-batch
description: Tables and columns 2026.11.0 added in one PR (#21213, steps 11.0.394 to 11.0.416, 11.0.425) before the jobs that read them: every job has landed; what is written and read by nothing
---

## Which of them still wait for their reader?
- None: every job has landed, and each table and column has a writer and a reader in the code (searched 2026-12-28 on `development`, comments left out).
- Written and read by nothing: `order_refund_attempts.checked_user_id` (who pressed "I Checked: It Went Out"; the site log names the person too) and `ws_time_rates.updated_by` (who last changed a rate).
- Architect (2026-12-28): both stay, as the row's own record of who did it. The rule takes out what no code reads or writes, or what came ahead of a job that was then dropped.
- `erp_settlements.changed_on` is in no SELECT, but its unique key `uniq_pair_day` needs it: without it a change of a closed period has no row of its own.
- `order_items.tax_reason` has one reader, India's papers (`includes/erp/india_papers.php`).

## What did the steps leave unsaid?
- They wrote no note, as their features were not there. The version's last step writes the notes (`last-step-of-the-version.md`).

## What happens to a column no code reads or writes when a version is cut?
- It leaves the steps, the `CREATE TABLE` and `baseline.sql` before the release (`columns-ahead-of-their-readers.md`), on the architect's word.

Tests: `tests/approved_columns_steps_test.php`.

Related: docs/memory/release/last-step-of-the-version.md, docs/memory/release/columns-ahead-of-their-readers.md
