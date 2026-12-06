---
name: bug-hunt-areas-seo-links
description: Bug hunt of the SEO internal link graph (seo_links.php, link_resolve): what it found and fixed, what read clean
module: link_resolve
---

## What did the hunt read?
- `seo_links.php` and the functions it calls for links: collecting a page's links, resolving them in the router's order, the per-page findings, the graph pass (orphans, click depth) and the `seo_issue` rows it rewrites per scope.
