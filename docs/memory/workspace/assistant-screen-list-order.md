---
name: assistant-screen-list-order
description: A list screen's Sort: and Rows shown: in a talk's screen block, read from the list when the line goes; the answer names the order it read when its tool cannot sort so
---

## Why does the block carry the sort?
- Asked on the Products list about "the first 8 products shown on this screen", Claude read them in GET /products' own order (last change), not the screen's (Product Name). The block carried only `Shows:` and `Filters:`.
- Architect (2026-12-18): the list screen's block also carries `Sort:` (column and direction) and the page; where the read tool cannot read in that order, the answer says which order it used.

## What does the column add to the line?
- `viewLine()` in `assets/js/pg_assistant_panel.js` adds two parts to the server's line (`data-pg-assistant-view`) for a list (a source not `report:`), read from the screen's list table driver (`.pg-list-table` root's `pgListTable`) when the line goes: `Sort: Product Name ↑, Price ↓` and `Rows shown: 1–50 / 312`.
- `pgAssistantListParts()` makes them: at most three levels, a heading stripped of commas, brackets, colons and middle dots; rows are the `tr[data-pg-id]` not hidden, from 1 (lists scroll by keyset, no page numbers), out of the driver's `total`.
- The labels come translated from the column's `data-pg-assistant-list-words` (`Sort`, `Rows shown`). The talk (`pg_assistant_talk.js`) takes `opts.view` as a function, reads it again at send and redraws the about line when the field gets focus, since a heading click sorts and a scroll loads rows without a reload.

## How does the server read them?
- The line is the text in the brackets that end the words, from the closing bracket back to its matching opening one (`ws_talk_screen_line_text()`), so a value with brackets ("Customer: Acme (UK)") keeps the line.
- `ws_talk_screen_line_part()` tells a part by its value's shape, not its label (the person's language): `<heading> ↑|↓` joined by `, ` is the sort, `N–M / T` the rows, anything else a filter. `ws_talk_screen_filters()` keeps only filters; `ws_talk_screen_order()` gives `Sort: Product Name ascending, Price descending` and `Rows shown: 1–50 of 312, in this order`.
- A line sent before this change has neither, and the block is as before.

## What is the assistant told to do with it?
- `ws_talk_screen_order_line()` after the block, when a sort is told: the person sees the Sort line's order; Pinegrap AI's search_records sorts only orders, products and customers by its own values, Claude's Site API list reads take only their own sort; when what it read is in another order, it says which order in the answer and never calls those records the ones on the screen.

## Can the read tools read in the screen's order?
- Partly. search_records sorts orders (date, total), products (name, stock, price) and customers (spent, orders) (`workspace-ai-search-shop-records.md`, PT2); other kinds keep their own order. GET /products sorts only `oldest`/`newest` by last change; GET /orders `placed`/`placed_desc`; the other list routes mostly `oldest`/`newest` by id.

## Tests?
- `tests/assistant_screen_sort_test.php` (parts read off the line in English and Turkish, the block's lines, the order sentence, the JS parts in Node).

Related: assistant-screen-block.md, assistant-talk-told.md
