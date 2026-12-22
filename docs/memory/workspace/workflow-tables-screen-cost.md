---
name: workflow-tables-screen-cost
description: What a Data table's page (workspace_wtables.php) costs: queries, CPU and time before and after (376 to 73), what was read a row at a time, the parts read when opened, the $also and $kept arguments
---

## What was slow?
- Problem reports: average 16.3 s, longest 25.6 s, on a database server that answers slowly (`platform/database-answers-slowly.md`). The page ran about 380 queries; at 40 ms each that is the time.
- Three things grew with the site, not with the table: a query for each table the person reaches (its columns, its shares), for each channel holding or sharing a table, and three for each owner. The tables reached were listed four times a page, the channels four times.

## What was measured?
- Sandbox (PHP 8.3 built-in server with OPcache, MariaDB 10.11), Performance Log, mean of five: Orders 5,000 rows with two row links (tables of 5,000 and 3,000 rows), three lookups, a formula, a person and a record link; Customers 5,000 rows with three rollups; 67 tables, 43 channels, 60 people, 120 notes.

| Page | Queries | CPU ms | Time ms |
|---|---|---|---|
| Orders | 376 → 73 | 105 → 31 | 154 → 44 |
| Customers (rollups) | 401 → 75 | 74 → 63 | 114 → 82 |
| Orders, sorted | 376 → 74 | 302 → 257 | 366 → 280 |
| Orders, Calendar | 377 → 71 | 297 → 246 | 353 → 269 |
| Orders, Gallery | 383 → 74 | 288 → 236 | 348 → 255 |
| Orders, Board | 376 → 70 | 63 → 17 | 112 → 28 |
| The Data list | 175 → 50 | 58 → 12 | 72 → 19 |

- About 45 of the 73 are the panel's own (sign-in, config, main menu, footer).

## How are they read together?
- `$also`: a function that remembers its answers takes the others about to be asked and reads them in the same query: `ws_wtable_home_channel()`, `ws_flow_channel_readable()`, `ws_wtable_owner_present()`, `ws_wtable_lookup_columns_of()`. A new loop over tables or channels calls it once with the whole list first; `ws_channels_can_read_ahead()` does it for the person's memberships.
- `ws_wtables_reached()` reads the shares once and hands each table its own (`ws_wtable_access($viewer, $table, $shares)`). `ws_members_among()` and `ws_rights()` share one rule, `ws_rights_is_member()`.
- `$kept`: the screen gives `ws_wtable_joined_fill()` and `ws_wtable_link_texts()` one array, so a linked row is read once (`ws_wtable_link_rows_kept()`). A request that writes rows passes none.
- `$reached()` and `$channels_read()` in the screen: one list each for all drawers.

## What is read only when it is opened?
- The row drawer's row link fields: the page draws the cell's own row (`ws_wtable_link_choice_now()`), `?id=N&wt_later=choices&column=C` gives the rest when the drawer opens. A save before that sends the same. The page lost 420 kB.
- The notes of the Import windows: `?wt_later=notes`. Each answer asks the right the part had on the page.
- A failed read: "This part could not be loaded." and "Try again".
- The page of rows is read for the Table view alone; Calendar and Gallery take the filtered rows already read.

## What is left?
- A sort, a filter, "All rows" totals, Calendar, Gallery and the Board's read take every row (at most 5,000): 250 ms of CPU, by design (`workflow-tables-query.md`). With "All rows" a cell saved in the grid reads them too; with "Rows shown" only the rows on the screen.
- `ws_canvas_uses()` reads a message for each canvas bound to a table.
- No index is asked for: the only reads without a key go over the shares and the columns of all tables, both small.

## What would a report have had to hold?
- The query count beside a script's time: 380 queries at 16 s would have said it without a sandbox.

Tests: `tests/workspace_wtable_screen_queries_test.php`.
