---
name: site-search-hunt
description: Bug hunt of the site's own search for visitors (2026-12-11): promoted and section results listed twice, the legacy page's untranslated prompt; what read clean and what was left
module: site_search_tuning
---

## What was the area?
- The search index (`update_search_index.php`, `includes/fn/site_search.php`), the query helpers, the Search Results widget (`_pg_sw_search_collect()`, `_render_system_widget_search_results()` in `includes/fn/widgets.php`), synonyms and promoted results (`includes/fn/site_search_tuning.php`).
- The legacy Search Results page (`get_search_results.php`), `article_suggest.php`, the translated search (`includes/translate/search.php`), search sections and `assets/js/pg_search_highlight.js`.
- Left out: search statistics, Search Console, the Workspace and panel searches.

## What did it fix?
- A product named on a promoted line was listed twice: pinned, and again as its catalog row, whose address carries `?previous_url_id=` (`search-synonyms-promoted.md`).
- A page the typed word and a synonym pointed at two of its search sections (`?highlight=…#section`) was listed twice, and a pinned page stayed in the list beside its section row. Both compare `pg_search_result_address()`.
- The legacy page's simple search (system layout) printed "Please enter a keyword or phrase to search." in English on every language; now `lang()`.
- The legacy page wrote a product photo's stored sides into its `<img>`, so a photo taken upright with a phone stood squashed in the results; both lists measure it as it is shown (`pg_image_display_size()`).

## What read clean?
- `pg_search_boolean_terms()` and the i/ı readings (operators, phrases, inner `@`, brackets), the live filter, the type labels, `pg_search_fulltext_items()` on a failed query.
- The widget: folder fence and visitor fence, catalog only behind a detail page, escaping of every token, the heading, paging, counting on the first page.
- `article_suggest.php`: method, folder, length and rate checks; rows without files.
- The highlight script writes marks with `textContent` only.
- The index delta (pages and `?r=` records), the page loop's skip rule.

## What was left?
- In the advanced search the catalog is asked with `"` and `+` removed only, so `kalem*` or `-silgi` find pages but no product (the legacy page does the same).
- A promoted line naming a product or record address is not checked against its detail page's folder, as a page address is.
