---
name: site-search-classic-limit
description: How many products the classic Search Results page (get_search_results.php) prints: the best 100 and a sentence that says so, as for the pages found (#19370)
---

## How many products does the classic site search print?
- The best 100 by relevance, then a sentence that says only those are shown, the same as the page part of the screen. It holds for the simple and the advanced search, and for custom and system layouts.
- The cut and the sentence are `pg_catalog_search_best()` and `pg_catalog_search_best_text()` (`includes/fn/classic_catalog.php`), shared with the search of the classic Catalog page.
- Symptom before: every matching product was printed on one page, so a common word in a big shop gave a page of thousands of rows.
- Test: `tests/search_results_catalog_link_test.php`.

## Does the designed search widget need the same limit?
- No: it pages its results (`limit`, 20 unless set) and prints an honest total.

Related: docs/memory/designer/search-results-catalog-detail-page.md, docs/memory/commerce/classic-catalog-search-limit.md
