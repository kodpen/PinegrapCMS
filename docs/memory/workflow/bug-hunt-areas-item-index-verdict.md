---
name: bug-hunt-areas-item-index-verdict
description: Bug hunt of item addresses and their index verdict per language and the bare item page's noindex (#14778), 2026-12-10: no fault found, what read clean, what was left
---

## What was looked at?
- The files of #14778: `includes/translate/seo.php` (`pg_tr_item_of_path()`, `pg_tr_indexable()`, `pg_tr_page_verdict_keep()`, `pg_tr_item_verdict_keep()`, `pg_tr_item_verdicts()`, `pg_tr_sitemap_render()`).
- `includes/translate/store.php` (`pg_tr_invalidate_pages()`, `pg_tr_item_invalidate_sql()`, `pg_tr_language_purge()`), `get_page_content.php` (canonical, robots meta, `$pg_item_view_bare`), the bare marks in `includes/fn/widgets.php` and `includes/fn/widgets_catalog.php`, and the step `11.0.320` (read only).
- Also `includes/translate/render.php` (where the verdict is kept and the head alternates read), `pg_sw_page_item()`, `pg_tr_owner_saved()` and every caller of `pg_tr_invalidate_pages()`. Tests: `tests/translate_item_verdict_test.php`, `tests/item_view_bare_test.php` (pass).

## What read clean?
- Every path that drops page answers drops the item answers with the same page and language conditions: a translation write, Settings > Languages save, a page or shared component save, a language removed, Clear cache, a new drawing rules version (only `0` rows).
- No answer is kept for a query string, a deeper address, a 404 (an item deleted or unknown) or a site before the step; a renamed item's old row stays, which nothing lists.
- The bare mark: only with no `?r=` / `?pid=` / segment, never on the home page or in an e-mail or the SEO pass; a page with a catalog listing and a product view drawn bare is noindex, as sitemap.xml already leaves such a page out (`visitors/sitemap-listed-pages.md`).

## What was left, and why?
- The table's `utf8mb4_unicode_ci` key compares `çay` and `cay` as one item, so two items differing only by such letters share a row; not checked on a database (none in the hunt's container), and changing it is a schema question.
- Saving the detail page of a pretty record address leaves the rows kept under the list page (known, `visitors/translation-item-verdict.md`).
- No fix, so no PR code; no `bug` issue opened.
