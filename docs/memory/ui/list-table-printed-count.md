---
name: list-table-printed-count
description: A list on the list table driver on paper (Ctrl+P) - the line "This print holds 100 of 256 rows" while rows are not loaded, when it says "and the list goes on", when it is not there
module: list_table
---

## What does a long list say on paper?
- Paper holds the rows loaded on the screen alone, 100 at first. Above them stands "This print holds 100 of 256 rows." (`.pg-paper-note`, seen on paper only). Before #23403 nothing said that rows were missing under a heading of "256 records".
- One place for every list: `Driver.paperNote()` in `assets/js/pg_list_table.js`, asked on `beforeprint`, so the numbers hold after rows were loaded, a search, a filter or a row taken away. The words are `paper` and `paperMore` of `pg_list_table_texts()`.
- No line when no batch is left, whatever the count said when the list was opened.

## When does it say "This print holds 100 rows and the list goes on."?
- While the whole number is not known: an Orders list whose count comes later (`commerce/orders-over-years-late-figures.md`), a list that got more rows than were counted, and All Duplicate Contacts searched on one of its pages (`contact-list-duplicates-view.md`).

## Why not every row?
- A shop has tens of thousands of orders or log lines; the whole list goes out with "Export this view to Excel".

Tests: `tests/list_table_paper_note_test.php`. Related: docs/memory/ui/panel-printed-pages.md, docs/memory/ui/list-table-driver.md
