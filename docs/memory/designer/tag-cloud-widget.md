---
name: tag-cloud-widget
description: Tag Cloud widget (tag_cloud_region): the classic <tcloud> region in the designer; which keywords, their order, size and weight, the search links, translation, what is left out.
---

## What is it?
- Kind `tag_cloud_region` (`includes/fn/widgets_tag_cloud.php`; not `tag_cloud`, the region node's type), label "Tag Cloud". `cfg.search_page_name` names a search results page as `<tcloud>name</tcloud>` does; the picker and a new widget's default also offer the pages carrying the Search Results widget (`regionData.tag_cloud_widget_pages` from `pg_sw_widget_pages('search_results')`, merged by `_sdTagCloudPageNames()`); the classic region node keeps only the classic pages. See [[classic-regions-in-designer]].
- Keywords stay on products and pages (`tag_cloud_keywords`, `_xref`), read per request. No Messages block, no edit chip.

## Which keywords, in which order?
- `pg_tcw_keywords()`, as the classic region: the 25 used most by the page's catalog items (through the xref, joined rather than the classic OR of every item) when the page searches them, else by the site's pages. `pg_tcw_rows()` and the classic region order them with `pg_geo_label_compare()`.
- Pages count only in folders the visitor may view, as site search: `pg_tcw_page_keyword_counts()` ([[tag-cloud-widget-hunt]]).

## What if the page is built with the Search Results widget?
- A site installed from a design template has no classic search results page, so the picker was empty and the widget drew nothing (#4480, PR #4575). When the name is not a classic page, `pg_tcw_widget_search_page()` finds the page's Search Results widget and `pg_tcw_widget_keywords()` reads by its `search_scope`: the pages' keywords (`tag_cloud_keywords`, `item_type = 'page'`) and, for products, the keywords on the product groups shown as a selection and on the enabled products of the browse groups under its `product_group_id` (root when 0), read live, since the xref rows exist only for classic pages. `pg_tcw_merge_keywords()` (pure) adds them, case folded, and keeps the 25 used most. Links go to that page with `?query=`.

## Which page does a new widget take?
- An open page (`public`, `registration` or `guest` folder) of the design being edited, `_sdTagCloudDefaultPage()`; none when there is none. The first name sent links to another design's draft (#4818). `pg_tcw_page_info()` (pure) gives the picker each page's design and audience (`regionData.tag_cloud_page_info`); the picker lists this design's pages first and marks the others with the design name and "not public".

## What does a row hold?
- `__tag_name` (translated with `pg_tr_text()` on a page in another language), `__tag_keyword` (as stored), `__tag_url` (`OUTPUT_PATH` + page name + `?query=` stored keyword: the search matches the stored word), `__tag_count`, `__tag_size` (the classic size, 100-200 percent), `__tag_weight` (1-5 from the size, steps of 25).
- Flags `has_tags`, `no_tags`. Static tokens `__search_page_name`, `__tag_total`.

## What if the search page is in Drafts or the Recycle Bin?
- Both page lookups append `pg_tcw_on_site_page_sql(pg_page_off_site_folder_ids())` (pure): the cloud draws `no_tags`, not links visitors cannot open (2026-12-06). The classic `<tcloud>` region's two lookups too: it draws nothing (#14127).

## How are keywords escaped?
- `pg_tcw_escape_tokens()` (pure): `h()`, then every caret as `&#94;`. Two `^^` runs in a row paired as one token and the sweep cut the markup between (2026-12-06).

## How is the size drawn?
- Not as the classic inline `font-size: N% !important` (`style` is refused as an attribute value, [[widget-attr-bindings]]). The starter row holds five links, one per weight, each with `show_if __tag_weight eq N` and a Bootstrap size class (`fs-6` .. `fs-2`, about 100% to 200%): real elements a design restyles one by one.

## What is left out?
- The classic `software_tag_cloud` class and `&nbsp;` separators (a flex row with gaps). A `tag_cloud` region node becomes this widget with "Make designable" ([[region-node-to-widget]]).
