---
name: data-tables-screen
description: The Data screen with the Workspace off (DT11): its gate, the screen's actions the switch lets through, the channel parts left out, the problem line of a table tied to a channel
module: data_tables
---

## Does the Data screen open with the Workspace off?
- Yes, once Data's tables are there: `workspace_wtables.php` calls `ws_screen_gate($user, false, false, false, true)`; its `$data` flag lets `pg_data_enabled()` (`data-tables-gate.md`) through as `$flows` does for flows (`automation-flows-screen.md`). The team and its rights are the same; a person outside the team is refused as before.
- The list, a table and its views (table, board, calendar, gallery), the row drawer, columns, shares, the bin, downloads and imports from a file all work.

## Which of its actions answer with it off?
- The screen posts to itself (`wt_action`) and sends no `ws_` panel action (seen in the browser), so `ws_action_switch_allows()` is not asked for it. Each post asks `ws_wtable_action_switch_allows($action, $_POST, ws_enabled())` (pure, `includes/fn/data_tables.php`) first; a refusal says "The workspace is not switched on." and goes back.
- Off, only `ws_wtable_actions_without_workspace()`: tables, columns, rows, the bin, shares, imports from a file. A share with a channel (`target` `channel:…`) and a file read from a channel's message (`message`) are refused; taking a channel share back is not.
- Refused off: `table_home` (Belongs to), `card_post` (Show in the channel), `import_note` (notes are the Workspace's), `flow_from_table` (Run from table makes task boxes, which need the Workspace). An import kept with a channel is written as the person's own table.

## What does the screen leave out with it off?
- The list: the Channels scope and the channel names (`$with_channels`); the empty list's line does not offer a channel; no Canvases column (`ws_wtable_list_columns($workspace_on)`, canvases are the Workspace's; #16029).
- A table: Channels in the Share window's Share with, whose label reads "Colleague to share with" ("Share with" was translated "person or channel"; #16029), Belongs to, Show in the channel, Show on a canvas, Run from table, Rows/Table from a note, the canvases that use it. The page's description reads "A table in Data.".

## What does a table tied to a channel show?
- A problem line under the bar (`ws_wtable_workspace_problems()`, pure, a warning alert, in place of the "Table of the channel" note): the channel it belongs to, and how many channels it is shared with. The tie is kept as it is and works again once the Workspace is on; a channel share is still listed and may be taken back.

## How was it checked?
- `tests/data_tables_screen_test.php`: every case of the screen's switch is let through or named as refused, the channel requests, the problems, the gate and the left-out parts (source).
- PR for DT11 ran the sandbox with the Workspace on and off at 1440 and 390 px: the list, a table shared with a channel, a channel's table with a long name, the board; the refused posts.
