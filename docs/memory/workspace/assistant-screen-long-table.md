---
name: assistant-screen-long-table
description: "Watch my screen" and a long table: 50 rows in full, the later rows by id and name while the text has room, what is not read is counted; how a row's name is found
module: assistant_panel
---

## What does the text hold of a table with more than 50 rows? (#22919)
- The first 50 rows in full (`ROWS` in `assets/js/pg_assistant_watch.js`), then every later row on the screen as `Row by name: 251 | SKU51 | Mug 51`. The table's first line says so.
- Before, rows 51 to 100 were not read, so "which of these are on my screen?" had no answer for the lower half of a panel list, which shows 100 rows.
- Architect (2026-12-28): 50 rows in full, then id and name alone; another column of a later row is answered by the list's own tool, never by a guess. The sentence for the assistant stands in `ws_talk_screen_view_told()`; for a connection from outside in the table's first line and in `details` of `workspace.screen.get`, whose description is at its 600 characters.

## Which text makes way for which?
- The short lines take only the room the rest of the screen leaves in the 12,000 characters (`fitNames()`), so no button, total or help line goes for them. Those without room are counted: "Rows not read: 8 more rows stand on the screen below these …".
- Measured on a sandbox at 1440 px, 100 rows each: Pages told all (9,901 characters); Products with 28 of the 50 later names cut at 60 characters told 42 of them (11,901 characters); about 35 ms to read. (confirmed 1, 2026-12-28)

## How is a row's name found?
- `rowName()`: the record's id (`data-pg-id`), the first cell that says something and is no picture, the cells of name columns (`NAME_COLUMN`: `name`, `…_name`, `title`, `short_description`) and the record's label (`data-pg-ref-label`) when the row draws it in the open.
- The label alone is not enough: a product's is its SKU, and a submitted form's its reference code.
- A table that is no panel list has no such marks: its first two cells.
- A secret cell says "(not read)" here too, also when the label holds its text.
- A new list whose name stands in another column gives that column a key that `NAME_COLUMN` knows.

Tests: `tests/assistant_screen_reader_test.php` (`long_table`).

Related: assistant-screen-view.md, assistant-screen-list-order.md
