---
name: bug-hunt-areas-tag-cloud-widget
description: Bug hunt of the Tag Cloud system widget (2026-12-06): keyword carets cutting the row, a search page in Drafts or the Recycle Bin still linked; what read clean, issue #14127
---

## What was the area?
- `includes/fn/widgets_tag_cloud.php` whole: the page lookups (classic search results page, page with the Search Results widget), `pg_tcw_keywords()`, `pg_tcw_widget_keywords()`, `pg_tcw_merge_keywords()`, `pg_tcw_rows()` (order, size, weight, links), the render and its escaping. Compared with the classic `<tcloud>` block in `get_page_content.php` and `update_tag_cloud_keywords_for_search_results_page_product_group()`. Code only; no screen changed.
- Earlier hunts not repeated: `bug-hunt-areas-catalog-manager.md`, `bug-hunt-areas-page-versions-publish.md` (hidden pages' keywords).

## What did it fix?
- A keyword holding `^^` cut the row's markup: two runs in one row paired as one `^^token^^` for `pg_sw_sweep_tokens()`. Now `pg_tcw_escape_tokens()` writes carets as `&#94;`, as the comments and Google reviews widgets do.
- A search results page moved into the Drafts folder or the Recycle Bin kept its cloud of links. Now `pg_tcw_on_site_page_sql()` in both lookups; the cloud draws `no_tags`.
- Tests: `tests/tag_cloud_widget_test.php`.

## What was left?
- #14127: the classic `<tcloud>` region (`get_page_content.php`, outside the area) had the same Drafts/Recycle Bin fault; fixed with the same filter.
- A search page in a members-only folder still gets links: the picker marks such pages "not public" and a new widget never takes one (`designer/tag-cloud-widget.md`); a design may mean it.

## What read clean?
- Links: `OUTPUT_PATH` + `encode_url_path()` page name + `?query=` + `urlencode()` keyword, the parameter the Search Results widget reads; spaces, quotes and other scripts encode. Every token goes through `h()`.
- Sizes and weights match the classic step; one count gives every keyword 100% and weight 1.
- The widget's catalog read matches the classic sync (select groups' keywords, enabled products of browse groups, each item once).
