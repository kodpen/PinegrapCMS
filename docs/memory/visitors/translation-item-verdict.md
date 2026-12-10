---
name: translation-item-verdict
description: The reviewed policy's kept answer for an item address below a page (/blog-detay/<item>): page_item_translations, who writes, reads and drops it, the schema probe (#13081)
---

## What is kept for an item address?
- A record or product on its own address one segment below a page (`/blog-detay/<item>`, `/arac/<item>`) keeps its reviewed-policy answer in `page_item_translations` (page_id, language, item, indexable; primary key on all three), schema step `11.0.320` of 2026.11.0 (`upgrade_2026_11_0_page_item_translations()`).
- Owner (2026-12-10): a separate table, not an `item` column in the key of `page_translations` (the cache table every body read uses).
- `item` is the segment decoded and lower-cased; `page_id` is the page named by the first segment (for a pretty record address that is the list page in the address).

## Who writes and reads it?
- `pg_tr_page_verdict_keep()` hands an address that is no page to `pg_tr_item_verdict_keep()`: a row for an item answered 200 without a query string. `?r=` / `?pid=` addresses and deeper paths keep none.
- `pg_tr_item_of_path($url, $root, $index)` (pure) maps an address to `page_id` + `item`; a segment longer than 255 letters is no item. Tests: `tests/translate_item_verdict_test.php`.
- `pg_tr_indexable()` reads `pg_tr_item_verdicts($language, $page_id)` (one query per page), so the item page's head alternates and `pg_tr_sitemap_render()` follow `pg_tr_index_decide()` as for a page.
- Before the step: `pg_tr_item_verdict_ready()` (`pg_schema_has('page_item_translations')`) is false, nothing is written or read, item addresses stay not offered (the behaviour before #13081).

## What drops it?
- `pg_tr_invalidate_pages($language, $page_id, $verdicts)` runs `pg_tr_item_invalidate_sql()` with the same page_id / language conditions: all rows, or with `$verdicts = false` only the `0` rows. `pg_tr_language_purge()` deletes the language's rows. The count `pg_tr_invalidate_pages()` returns stays the page rows.
- A record save opens a translation job, whose write drops the language's answers (`translation-index-verdict.md`). Saving the detail page of a pretty record address does not drop rows kept under the list page's id; they are corrected on the item's next draw.
- No fallback count of the record's stored texts (no fallback since PR #1176).
