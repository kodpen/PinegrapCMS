---
name: bug-hunt-areas-site-search-stats
description: Bug hunt of the site search statistics (2026-12-05): the rollup count, the click count, the Site Search section of Visitors and the dashboard card
---

## What was the area?
- `includes/fn/site_search_stats.php`, the Site Search section of the Visitors overview (`includes/visitors/site_search.php`), the dashboard card `includes/dashboard/v2/cards/sitesearch.php`, the click beacon in `page_view.php`, and their tests.

Related: docs/memory/visitors/site-search-rollup.md, docs/memory/workflow/bug-hunt.md
