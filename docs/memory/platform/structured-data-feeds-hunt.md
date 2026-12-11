---
name: structured-data-feeds-hunt
description: Bug hunt of structured data and list feeds (2026-12-11): what a page's JSON-LD and its ?rss=true feeds got fixed, what was read clean, what is left
module: widgets
---

## What was the area?
- What a published page tells search engines and feed readers: the JSON-LD of a page and its lists, a page with several lists announcing each list's feed, the RSS feed of a list, full text by the RSS role Content (`get_page.php`, `get_page_content.php`, `includes/fn/seo.php`, `includes/fn/widgets.php`, `includes/fn/widgets_catalog.php`).
- The Google product feeds are out of it (`commerce/product-feeds-hunt.md`).

## What was fixed?
- Filled in as the hunt's PR lands its fixes.

Related: docs/memory/designer/catalog-rss-structured-data.md, docs/memory/platform/structured-data-additions-rules.md, docs/memory/workflow/bug-hunt.md
