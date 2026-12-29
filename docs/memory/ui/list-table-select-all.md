---
name: list-table-select-all
description: Select all (Ctrl+A) in a list table driver list stands for the rows counted: as_of is the moment of the count, up_to the highest id where a list has no creation time
module: list_table
---

## Which rows does Select all stand for?
- Those the list counted when its first rows were read, the number on the bar. A row made later is in neither, however long the screen stays open.
- `pg_list_table_page()` answers `counted` (the server's time) and, for a source without `created`, `newest` (`MAX(id)` of the count's query, or of the rows read when they are the whole list: `list-table-first-batch.md`). The page carries them as `data-pg-list-now` and `data-pg-list-newest`, a first batch from `list_table_rows` as `now` and `newest`.
- The search words of the selection are cut as the table cuts them: `pg_list_table_search_terms()` (`list-search-phone-number.md`).
- The browser sends `as_of` and `up_to`; `pg_list_table_selection_where()` adds `created <= as_of`, or `id <= up_to` where there is no creation time.

## Why?
- Until #18481 `as_of` was the moment of the press, and a list without `created` had no limit at all: a contact added between opening the list and Delete Selected was deleted for good.

## What does it not cover?
- An older record that moves into the view meanwhile (a contact put in the group shown) is still taken in a list without a creation time.
- The Excel export of a whole-list selection reads the same payload, so it follows the same rule.

Related: docs/memory/ui/list-table-driver.md, docs/memory/ui/many-rows-one-action-hunt.md
