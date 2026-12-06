---
name: bug-hunt-areas-seo-links
description: Bug hunt of the SEO internal link graph (seo_links.php, link_resolve.php), 2026-12-06: the six faults it fixed and what read clean
module: link_resolve
---

## What did the hunt read?
- `seo_links.php` and what it calls for links: the link collection in `pg_seo_analyze_html()`, `includes/fn/link_resolve.php` against `router.php` and `get_page.php`, the per-page findings, the graph pass (orphans, click depth), the `seo_issue` scopes of `pg_seo_store_issues()`, and where findings are drawn (`seo.php`, the API, the designer).

## What did it fix?
- Short links the router skips (binned, pattern, expired, used, destination gone) counted as working; an address only a `*` pattern answers was reported broken; a page in an archived folder or the bin and a file in the bin passed; a path after a custom-layout page passed; the home page could be an orphan. Rules now: `visitors/seo-link-router-parity.md`.

## What read clean?
- Scopes: `structure`, `links` and `graph` each delete only their own codes, a11y rows untouched; departed candidates lose their graph rows, depth and score.
- A failed query is fatal outside the upgrade runner (`pg_db_run()`), never read as no links.
- The breadth-first walk visits each page once (cycles end), its reads are two scans.
- Details are escaped where drawn (`h()` in `seo.php`, `esc()` in the designer); a `link_to_private` detail is the page name the public page's own link already shows.

## What was left?
- The graph pass runs while products or records are still queued (only pages gate it); not changed, since gating on records could hold the graph back on a site whose records never finish.
