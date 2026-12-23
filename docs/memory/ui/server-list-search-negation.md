---
name: server-list-search-negation
description: A !word in the search box of a list paged on the server leaves out the rows holding it, as in the browser; built in pg_list_table_search_where(), not pg_list_search_where()
module: list_table
---

## What does a !word find on a list paged on the server?
- Every row that does not hold the word, like a list searched in the browser (`pgListTurkishMatch()`, `client-list-turkish-search.md`). `!home` on Pages shows every page whose row lacks "home"; `bag !red` needs "bag" and no "red".
- A lone `!` or a one-letter `!a` is skipped, quotes in the word are dropped, as in the browser. Select all over a search (`pg_list_table_selection_where()`) takes the same rows.
- Before issue #14072 the server looked for the text `!home` itself (`LIKE '%!home%'`) and showed an empty list.

## How is it built?
- `pg_list_table_search_where()` (`includes/fn/list_table.php`) splits the words: the others go to `pg_list_search_where()` as before; each `!word` is one `pg_list_search_where()` call wrapped as `NOT COALESCE((…), 0)`, so the Turkish folds and the labels apply to it too.
- `COALESCE`: a NULL column makes the LIKE NULL and `NOT NULL` would drop the row; the browser keeps a row whose cell is empty.

## Why not in pg_list_search_where()?
- The site search, the catalog, the 404 log, the Workspace frame and the contact list's field boxes hand it whole strings as one word; a `!` rule there would change what a visitor's site search for `!…` finds. The firewall log's figures follow the driver's rule too (`pg_waf_log_list_search()`, `log-screens-one-search.md`).

## What does a !"quoted phrase" do?
- It leaves out the rows holding the phrase, as in the browser: `pg_list_search_terms()` (`list_paging.php`) keeps `!"draft page"` (or `!“draft page”`) as one word `!draft page`. Before PR #17040 it split it into `!"draft` and `page"`, so the server left out "draft" and looked for the text `page`.
- A quoted phrase that starts with ! (`"!red"`) still reads as `!red` and leaves out "red"; the browser looks for the text `!red`. The terms are plain strings, so a mark for it would change every caller.

Related: docs/memory/ui/server-paged-lists.md
