---
name: bug-hunt-areas-product-feeds
description: Bug hunt of the product feeds (2026-11-29): restricted GTINs and stopped builds' work files fixed, what was read clean, what is left (VAT, variant attributes)
module: product_feeds
---

## Which area was it?
- `includes/fn/product_feeds.php`: the OpenAI JSONL/CSV and Google TSV/XML files, their prices, variants, escaping and a big catalog (`workflow/bug-hunt-areas-13.md`). Rules: `commerce/product-feeds.md`.

## What was fixed?
- A GTIN with a valid check digit went out whatever it was: "0000000000000" typed as a placeholder, a scale or in-store label (prefix 2, 02, 04) or a coupon number (05, 98, 99). Merchant Center flags them "Restricted GTIN" and limits the product. `pg_product_feed_gtin()` now leaves them out; `identifier_exists` becomes "no" when no MPN is left either.
- A build stopped by a time or memory limit (a big catalog from "Save and build now" ran under the request's 30 s) left its `.tmp-` work file, as large as the feed, in `data/feeds/` for good. The build now raises the limit to 600 s and deletes work files older than 6 hours (`commerce/product-feed-streaming.md`).
- Tests: `tests/product_feeds_test.php` (`gtin_restricted_ranges`, `sweep_work`).

## What was read and found clean?
- Prices: integers to "1499.00 TRY" with no float; sale price only above 0 and below the price, also in a market; the guest's offer prices.
- Escaping: XML through one helper (control bytes dropped, `]]>` broken), CSV quoting per RFC 4180, TSV tabs and line breaks as spaces, JSONL invalid UTF-8 substituted, `%2C` inside image addresses, `variant_dict` as JSON in CSV.
- Big catalog: 500 products a query by id, rows streamed per chunk, the CSV/TSV work file escape gives every byte back, rename over the old file.
- OpenAI availability values (backorder allowed), 150/5000 character cuts, binned products (`enabled = 0`) and binned catalog pages (bin folders read private).

## What is left?
- Prices go out as `products.price`, without VAT, as the site shows them. Google asks for VAT-inclusive prices in Turkey and the EU; publishing `get_tax_inclusive_price()` would be a product decision, since the landing page would then differ.
- A variant family (`item_group_id`) carries no `color` / `size` to Google: the choices' labels ("Renk", "Beden") are not mapped to Google's attributes, so Merchant Center may warn about the group. A mapping needs a setting.
