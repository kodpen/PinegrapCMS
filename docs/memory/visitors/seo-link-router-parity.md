---
name: seo-link-router-parity
description: SEO link graph beyond the name lookup: short links the router skips, * patterns, archived or binned pages and files, a path after a custom-layout page, a record off the site, home never orphan
module: link_resolve
---

## Which short links count as a destination?
- Only those the router answers by name (`pg_link_short_link_answers()`, `includes/fn/link_resolve.php`): not one in the Recycle Bin, a `*` pattern, expired, a used one-time link, or one whose page, catalog page or file is gone. `pg_seo_link_maps()` reads `short_links.*` so a missing later column reads as its default.
- An address no name answers but a `*` pattern matches works: the router redirects it at the 404 (`pg_link_seo_verdict()`, name and stored form, no letter case, the first 5000 patterns by id as `PG_SHORT_LINK_PATTERN_LIMIT`).

## Which pages and files lead nowhere though they exist?
- A page in an archived folder or in the Recycle Bin (`gone_pages`): `get_page.php` answers 410 to a visitor. Before, the bin was reported as `link_to_private` and an archived folder passed.
- A file in the Recycle Bin (`gone_files`): `get_file.php` asks a visitor to sign in.
- A product or product group that is not on sale, the Recycle Bin included (`gone_products`, `gone_product_groups`): its address answers 410. Before, a link to it passed.
- A record off the site (`gone_records`, filled by the SEO pass alone): a withdrawn article or a draft, when no live record of the form has its name of today or an earlier one (`pg_seo_gone_records()`). Its record page answers 404. Before (#19469), the articles that still linked to a withdrawn one were not reported.
- Judged only on the record page everyone may open (`pg_ap_record_page()`): a view for signed-in visitors shows people their own unfinished records. A name no record ever had still passes there, as a widget may read the segment.
- The others are filled by the SEO pass and the designer's AI check: the prototype viewer's `pg_link_maps_for_items()` has none and answers as before.

## When does a path after a page name work?
- Only after a catalog, catalog detail, form list view or system-layout page: `get_page.php` looks any other page up by the whole name and answers 404, so `/events/2026` on a custom calendar view or `/contact/` on a custom page is broken. Same in the browser twin `assets/js/pg_link_resolve.js`.

## Can the home page be an orphan?
- No (`pg_seo_link_graph_findings()`): the site's address reaches it; a one-page site or links written as the bare host gave it `orphan_page`.

Tests: `tests/seo_link_router_parity_test.php`, `tests/seo_link_graph_findings_test.php`.
