---
name: bug-hunt-areas-list-paging
description: Bug hunt of the panel lists' shared helpers (list_paging, 2026-12-06): smart quotes, labels without marks, "56 years ago" fixed; issue #14072 for !word
module: list_paging
---

## Which area was hunted?
- `includes/fn/list_paging.php` and its callers' use of it: `pg_list_page_number()`, `pg_list_page_clamp()`, `pg_list_filter_known()`, `pg_list_search_terms()`, `pg_list_search_where()`, `pg_list_label_order()`, `pg_list_sort_items()`, `pg_list_cell()`, `pg_list_row_html()`, `pg_list_when()`; the sort state in `output.php` read only. Tests: `tests/list_paging_hunt_test.php`.

## What did it fix?
- Smart quotes: a phone keyboard types “red shoe”; the server split it into `“red` and `shoe”` and found nothing, while a list printed whole (`pgListTurkishMatch()`) reads it as one phrase. A phrase now opens with " or “ and closes with " or ”, and a quote that closes no phrase is dropped from its word (`"open` is `open`, as the browser reads it).
- Shown labels were matched with their marks (`mb_stripos`), so "yonetici" missed the Manager role "Yönetici" and "alisveris" the page type "Alışveriş Sepeti", though the columns are searched under an accent-insensitive collation. `pg_list_search_bare()` strips the marks on both sides (Normalizer, else a letter map); on a Turkish panel the fold of I, İ, ı and i runs on the stripped text.
- `pg_list_when()` showed "56 years ago" for a record with no stored time (0, empty, NULL from a join). It answers '' now; the cell's sort value is unchanged. The Contacts list's Last Visit had guarded this by hand.

## What was left, and why?
- `!word` (must be missing) works in a list printed whole but finds nothing on a server-paged list: issue #14072. `pg_list_search_where()` also serves the site search, the catalog and the 404 log with a whole string as one word, so the rule belongs to the list table driver's search path, outside this hunt's file.

## What read clean?
- Page number: empty, 0, negative, 2.5, text, arrays, `1e400`, ` 5`, `5 ` all give a whole page; the clamp after rows left the list.
- Search: LIKE wildcards and the backslash escaped in a bound pattern; Turkish `turkish_ci` and folded alternatives only on plain columns.
- Sort state: only codes the view offers reach ORDER BY, repeats dropped, `FIELD()` codes limited to `[A-Za-z0-9 _-]`. Cells: attributes escaped by `pg_list_row_html()`, keys kept by `pg_list_cell()`. `pg_list_filter_known()` callers pass strings only.

Related: docs/memory/ui/server-paged-lists.md, docs/memory/workflow/bug-hunt-areas-list-table-quick-edit.md
