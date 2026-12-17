---
name: data-site-writes-hunt
description: Bug hunt of data_rows.php's writes (add, update, delete): one_of on a list, an add's limits raced, a delete whose bin copy failed; what read clean
module: data_site
---

## What did the hunt fix?
- `one_of` on a list cell: the value was cast to text ("Array"), so every list was refused, or the request failed with "Array to string conversion". Now `pg_data_rows_one_of()` checks each item; an emptied list passes.
- An add's limits (`rows`, `rows_per_member`, `adds_per_day`) were counted outside any lock on a table without a key, and `rows` from the table row read before the write: two adds at once both passed. Now the add takes the table's lock (`pg_data_rows_write_locked()`) and `pg_data_rows_counts()` reads `row_count` again.
- A row delete whose bin copy failed (`ws_wtable_row_bin_put()` gave 0 while the bin exists) still removed the row for good, team and site alike. Now it stops with `not_saved`, 500 (`ws_wtable_row_bin_copy_failed()`).

## What read clean?
- The row scope (another member's row and a row of another table answer `not_found` alike), the update's revision held by the conditional UPDATE, closed and fixed columns refused naming them, the elapsed token spent once, the write limit counted for add, update and delete by address before the table is read, the cross-site check before the body.
- The team's CSV download guards text cells against formulas (`pg_csv_export_line()`); pg_data.js writes no markup.
- Data table rows have no `audit_log` table (`core/audit-trail-workspace.md`): no line is missing.

## What was left?
- A team member's own panel rows count toward their site `rows_per_member` (same user id). It stays so: a row belongs to the person who added it, wherever (`data-site-access.md`, "Whose is a row?").

Related: docs/memory/workspace/data-site-writes.md, docs/memory/workspace/workflow-tables-bin.md
