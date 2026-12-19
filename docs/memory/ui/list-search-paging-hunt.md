---
name: list-search-paging-hunt
description: Bug hunt of the server-paged lists' shared helpers in list_paging.php (2026-12-19, #17040): a !"quoted phrase" fixed; the search, Turkish folds, page number, stale filter and label sort read clean
module: list_paging
---

## What did the hunt read?
- `includes/fn/list_paging.php` but the export cell helpers (hunted in `list-view-export-hunt.md`): the search words, the LIKE pattern, the Turkish folds and charset checks, `pg_list_search_where()` with labels, the page number and its clamp, `pg_list_filter_known()`, the label sorts; with their callers where a fault could show.

## What was fixed?
- A `!"draft page"` in a server list's search box left out "draft" and looked for the text `page`, so the list came up nearly empty; the browser leaves out the phrase. `pg_list_search_terms()` keeps a `!"…"` phrase as one word `!draft page` (`server-list-search-negation.md`). Test: `tests/list_paging_hunt_test.php`.

## What read clean?
- `%`, `_` and `\` in a word stay plain: `pg_list_like_pattern()` escapes them with `\`, the LIKE default, and every connection pins `sql_mode` to `NO_ENGINE_SUBSTITUTION`, so `NO_BACKSLASH_ESCAPES` never drops the escape. Quotes and a lone `!` reach SQL only as bound values.
- Turkish: the `turkish_ci` and the `REPLACE` fold both convert the column to the connection's charset (utf8/utf8mb3 or utf8mb4, so MySQL 8 and MariaDB name a collation they have), whose default collation is case-insensitive even on a `_bin` column; the word is folded by the same rule. Labels match by the shown text, with marks stripped and folded.
- An empty search writes no condition; every caller handing a whole string checks it for '' first.
- `pg_list_page_number()`: 0, negative, 2.5, text, `page[]=1`, `true`, INF give page 1 or the cap; `pg_list_page_clamp()` answers 1 for a per-page or total of 0.
- `pg_list_filter_known()` compares as strings; the two screens trim the request value first.
- `pg_list_label_order()`: only safe codes are written; FIELD compares an INT column as a number. `pg_list_sort_by_order_and_name()` as described in `list-label-sort.md`.

## What was left?
- A quoted phrase starting with ! (`"!red"`) leaves out "red" on the server; the browser looks for the text `!red`. The words are plain strings, so telling the two apart changes every caller of `pg_list_search_terms()`.
- `pg_list_sort_items()` has no caller; its tie-break compares a number key as text ("10" before "9"), which shows nowhere today.
- `pg_list_sort_by_order_and_name()` has no tie-break past the name: two items with the same order and name may swap between loads on PHP 7 (usort is stable from PHP 8).

Related: docs/memory/ui/server-paged-lists.md, docs/memory/ui/server-list-search-negation.md, docs/memory/ui/list-page-number.md, docs/memory/ui/list-label-sort.md
