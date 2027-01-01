---
name: imported-shop-following-months-hunt
description: Bug hunt of the months after a WooCommerce shop moved in - orders, returns, feeds, bulk prices, second language, authors, data requests, another address
module: importers
---

## Which story was walked?
- The shop of `after-wordpress-moved-in-hunt.md` lives on (#24260, 2027-01-01), on the classic sample site: ordered, returned, fed out, re-priced, translated; authors switched on and deleted; a comment's writer asks for erasure; the Hostname changes.

## What was fixed?
- A product without a price was sold for 0.00 (`import-woocommerce.md`).
- A product with variations stood in one of its categories without a word (`import-set-one-category.md`).
- On a site with barcodes the feeds got no GTIN; "Sold individually" was dropped (`import-product-kinds.md`).
- Articles lost their author's name (`import-author-name.md`).
- "All content" made public articles of products, variations and coupon codes, and old product addresses were dead (`import-shop-posts.md`).
- Nothing said how the file's prices are taxed here (`import-prices-and-tax.md`).
- The erasure of somebody known by an address alone did not say that imported comments carry none: now a line under "Where the name may still stand".

## What read clean?
- One order of eight products (simple, variation, on sale, untracked, download, back order, free) through the Express Order: lines, tax, shipping, stock. Returned in part and whole: the amount, the stock of the right variation, the exchange choices.
- Export, a variation's price edited, import: that price alone changed. A bulk decrease, price history.
- Google feed rows; Turkish and English reports.
- Product, set, choices, category page and menu in a second language. A classic page's record texts are not in the store, as for records made here.
- Deleted author: the articles stay. Export and erasure of an author and of a customer who commented.
- Another Hostname: pictures, canonical, redirects, undo.

## What was left?
- A return needs the payment recorded to give money back: the order was paid offline.

## What was not tried?
- A marketplace account (its barcode is read from the product's barcodes, so the site has to use them), OpenAI's file, letters and PDFs as they look, a paid gateway.
- A full backup restored on a second server: only the Hostname was changed. An author's own sign-in.

Tests: `tests/imported_shop_following_months_test.php`.

Related: docs/memory/platform/after-wordpress-moved-in-hunt.md, docs/memory/platform/import-woocommerce.md
