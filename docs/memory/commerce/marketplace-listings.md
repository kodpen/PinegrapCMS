---
name: marketplace-listings
description: Rules for opening products on a marketplace (listings.php): product_group as article, category/attribute caching and unread attributes, SET order, Recycle Bin, stock tracking, n11 VAT.
---

## What is a listing "article"?
- A `product_group` that carries attributes. A group without attributes is a shelf in the store menu; offering it as a listing would make dozens of unrelated products the options of one listing. Filter: `product_groups_attributes_xref`.

## How are categories and attributes fetched?
- The category tree is cached per provider, or per site where the marketplace has a tree a site (`ebay-categories.md`). Attributes are fetched per category and on demand: fetching all of them is tens of thousands of calls against the per-minute limit. A read, even an empty one, records its time on the category so it is not asked again (`marketplace-category-attributes-read.md`).
- Attributes come from two sources: what the category wants from the product, answered once on the listings view; and the variant attributes (Trendyol varianter and slicer, n11 isVariant), which take the product's own option first (`mp_listing_variant_value()`: the name, then the VALUE) and the article's value as fallback; two products with the same variant values refuse the article (`marketplace-variant-attributes.md`, PR #1239).

## What if the category's attributes cannot be read?
- The article is refused with the error (`mp_listing_definitions()`): shown at once by "List on the marketplace" and written on the article row by the job; the queue tries again when the connector said `retry` (timeout, 5xx, rate limit). It used to be read as an empty list, so the mandatory check passed and the article went out with no attributes, the variant one included (#916, PR #1238). Only the first listing of a category and a forced refresh are affected; the cache answers otherwise.

## What happens when the category changes?
- Old answers are deleted. MySQL evaluates `SET` left to right and a later assignment sees the NEW value of an earlier column, so `attributes_json` is assigned BEFORE `remote_category_id`.

## Which products are not listed?
- A product without stock tracking is not listed (a listing needs a quantity; a zero listing opens already sold out). For the same reason `quantity` is never sent in stock sends for a non-tracking product.

## Are products in the Recycle Bin listed?
- No: `marketplace-listing-recycle-bin.md`.

## What is a listed product's key?
- The seller's code (`products.name`) for n11. For a provider with `'key' => 'barcode'` (Trendyol) the mapped `remote_code`, else the product's first barcode; no barcode = article refused (`mp_listing_items()`, `trendyol-listings.md`); approved: `remote_id` = content id (`trendyol-listing-status.md`). Items carry `stock_code` (the name), `barcode`, `brand`, `taxable` and `price_major` = the checkout's tax-inclusive price (`marketplace-price.md`).

## What else does an item carry?
- For a provider not keyed by barcode, `barcode` is the product's first one or '' (no refusal): eBay's identifier. `group_title` is the article's title.

## Where does a refusal show?
- A connector that answers at once (eBay) returns `data['results']` (code => ok, error) with `task_id` '': `mp_sync_send_listings()` gives the lines a local task id `now:…` and applies them with `mp_sync_apply_results()` after writing the mappings (`ebay-listings.md`).
- A non-retryable refusal from the connector's `create_listings` is written to the article row (`marketplace_category_map.last_error`) as well as to the queue rows; a retryable one only to the queue rows.

## How are VAT and images handled?
- VAT: n11 and Trendyol accept only 0/1/10/20; round to the nearest LOWER rate (rounding up would charge the buyer more).
- The pictures go in the shop's order: `pg_product_more_images()` (`data/products-images-xref-columns.md`).
