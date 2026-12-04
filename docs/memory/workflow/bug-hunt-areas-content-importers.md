---
name: bug-hunt-areas-content-importers
description: Bug hunt of the WordPress, WooCommerce and Shopify content importers and their undo (2026-12-04, #13340): five faults fixed, what read clean, what was left
module: importers
---

## What was the area, and what was read?
- `includes/fn/importers.php` (run, dry run, undo, job tick), `includes/import/wordpress.php`, `woocommerce.php`, `shopify.php`, `media.php`, `write_user.php`, `write_page.php`, `write_comment.php`, and their tests. Squarespace, Webflow, Wix and the product, contact, record and redirect writers were hunted in #12247.

## What was fixed?
- WooCommerce: a virtual or downloadable variation (Type `variation, virtual`) failed as an orphan and its parent was refused (`pg_import_woocommerce_type()`).
- WooCommerce: a sale scheduled for later, or already over, was the price at once; the `Date sale price starts`/`ends` days now count.
- Shopify: a file without `Variant Inventory Qty` (more than one location) imported every tracked variant as sold out; it is untracked now.
- WordPress: block editor posts with no paragraph block (pictures, lists) were wrapped in `<p>` and `<br>`.
- Undo: a page the delete path refuses (form submissions since the import) was counted removed and its row dropped while it stayed; now it is Kept.
- Tests: `import_woocommerce_test.php`, `import_shopify_test.php`, `import_wordpress_test.php`, `import_media_test.php`.

## What read clean?
- Undo: run lock, a running import stopped as failed before its rows go, kept kinds, the 30-day window; no unwrite answers false.
- Media: https only, `check_address` pinned, no redirects, the upload cap, the size variant fallback, one file per address across a resumed run.
- WXR cursor across requests, trash and auto-drafts left out, private and protected flags passed on, spam and pingbacks left out.
- Authors: disabled with no password (algo 3); every sign-in gate of `core/user-disabled.md`; undo keeps a claimed account.
- Report lines: `mb_substr()` replaces bytes that are not UTF-8, so the report and cursor still encode as JSON.

## What was left?
- A draft's local date is read as UTC: a WXR file names no time zone.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/import-framework.md
