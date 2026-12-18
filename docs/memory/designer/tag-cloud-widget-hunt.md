---
name: tag-cloud-widget-hunt
description: Bug hunt of the Tag Cloud widget (2026-12-18): private pages' keywords were shown to every visitor; what read clean.
module: widgets_tag_cloud
---

## What was fixed?
- A page in a private or membership folder (with "Include in site search" on and keywords) put its keywords in every visitor's tag cloud. Site search hides the page from a visitor without access, so the keyword told what the page is about and its link found nothing.
- Now the pages' keywords are read per keyword and folder (`pg_tcw_page_keyword_counts()`, joined to `page`) and kept only for folders `check_view_access($folder, true)` allows, as site search does. Case is folded by `pg_tcw_merge_keywords()`. Same in the classic `<tcloud>` region (`get_page_content.php`).
- The join to `page` also drops keyword rows of pages deleted by a path that left them behind.

## What read clean?
- Drafts and Recycle Bin pages and search pages left out (2026-12-06 fix holds).
- Equal counts: every keyword 100% and weight 1, as the classic step.
- Empty cloud: the `nav` carries `eo_visible_if: has_tags`, so nothing is drawn; there is no staff hint convention for empty widgets.
- `&`, quotes, `<` and `^^` in a keyword: escaped once by `pg_tcw_escape_tokens()`; the link is `urlencode()`d and both search pages read `?query=`.
- Translation: the shown word through `pg_tr_data_text()`, the link keeps the stored keyword (decided).
- PHP starter (`widgets_region_starters.php`) matches the JS starter.

## What was left?
- Keywords that differ only in inner spacing ("red  hat" / "red hat") count apart; rare, not changed.
- Ordering is case sensitive (`sort()`, `strcmp`): "Zebra" before "apple", as the classic region.
