---
name: search-file-readers
description: Which person a file found by the site search is listed for, where that is asked (the file gate), what the counts are made of, which readers of search_items list files
module: site_search, site_search_tuning, file_open
---

## Who is a found file listed for?
- For whoever `pg_file_open()` lets open it, asked when the rows are read (`pg_search_items_files_open()`, called by `pg_search_items_open()`), so for the classic search page and the Search Results widget alike and before anything is counted: every figure is of the rows left. A new reader of file rows in `search_items` goes through `pg_search_fulltext_items()`.
- A refusal by the folder's own access (private, guest, registration, membership) does not count there: the search's folder fence decided it, and it lists a page or file one can sign in to.
- One question for a list, whatever its length: 9 to 13 queries (measured 2026-12-27). Not `pg_files_beyond_folder()`: it asks for nobody and would keep a room's file from its own members.
- The other readers list no file: records in another language, the notification picker, `site_content.php` (the assistant, the Site API).

## And a file named by a promoted result?
- `pg_search_promoted_row()` looks the address up as `get_file.php` does (`files.name`, before any page, as the router) and asks `pg_file_open()` for the visitor who searches: any refusal is no row. Before, the "Recommended" row was drawn for everybody, with the title or the file's name. The language prefix and an old `files/` in front of the name are cut as the router cuts them.
- Stricter than a found file: one behind a sign-in (guest, registration, membership) is no promoted row until the visitor may open it.
- A promoted page is held back by its folder when the line is the page's bare name. A line naming something below a page (`urunler/kahve`), a language's page (`en/fiyat`) or a short link is drawn for everybody.

Tests: `tests/folder_hidden_test.php`, `tests/site_search_tuning_test.php`.

Related: docs/memory/designer/site-search-document-text.md, docs/memory/workspace/workspace-file-address-gate.md
