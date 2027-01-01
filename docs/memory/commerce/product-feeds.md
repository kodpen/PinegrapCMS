---
name: product-feeds
description: Product feed builder (includes/fn/product_feeds.php, PR #561): which products go into the OpenAI JSONL/CSV and Google TSV/XML feeds, field rules, skip reasons, variant families, writers
---

## What exists?
- `product_feeds.php` builds feeds in `openai_jsonl`, `openai_csv`, `google_tsv` or `google_xml` (RSS 2.0 from the TSV's rows, #10133: product-feed-google-xml.md): `pg_product_feed_render()` in memory, the daily build streamed (product-feed-streaming.md). Setup, build, feed.php: product-feed-serving.md.
- Tests: tests/product_feeds_test.php.

## Which products go in?
- Enabled products in a group the catalogs show: `pg_product_feed_catalog_roots()` takes the group of each legacy catalog page and each Catalog widget (0 = the top-level group) whose page is in a public folder, and `pg_product_feed_group_index()` walks enabled groups under them. Templates keep dues, exam, event and membership groups under the top group.
- Left out, with a reason count in `skipped`: `no_address` (no address_name), `donation`, `recurring`, `no_price` (price ≤ 0), `not_in_catalog`, `excluded_group` (any of its groups under `excluded_group_ids`).
- Whole-feed errors: `ecommerce_off`, `no_catalog`, `no_detail_page`, `detail_page_not_public`, `no_seller_name` (OpenAI), `no_market`, `unknown_format`.

## How is a product described?
- URL: site base + `pg_sw_catalog_detail_page_name(0)` + `/` + address_name, as the cart links products. Images: `image_name`, then the gallery as saved, only files that open and [[product-picture-other-site]], max 1 + 10.
- Title: `_pg_product_rss_title()` (as RSS/JSON-LD), 150 chars. Description: plain text of `full_description` (block starts and ends become spaces, #4729; also dl, dt, dd, figure, figcaption, pre, header, footer: a spec list gave "Ölçü40 cm", #8617), else meta, else short description, else title; 5000 chars. Text fields are entity-decoded, not tag-stripped ("<10 cm" stays).
- Price: `products.price` as "1499.00 TRY" from integers (in a market: market-product-feed.md); `sale_price` only when the offer price for everybody (`get_discounted_product_prices(false)`, below) is above 0 and below the price. Google rows also get `sale_price_effective_date`, to the end of the offer's last day (`pg_product_feed_sale_window()`).
- GTIN: GS1 check digit, no zeros or restricted range (#12525); ISBN-10 as its 978; the page's own markup too (#24111). Brand: product brand, else `default_brand` option.
- Variant family: the product's first select-type group gives `group_id` "G<id>" (never equals an item id) and the attribute choices (label without a trailing colon, "nothing selected" options skipped).

## Whose offer prices are published?
- A guest's, whoever builds the feed (panel "Save and build now", `product_feed_job.php` from a manager's browser, the daily job): `get_discounted_product_prices(false)` switches `pg_offer_guest_view()` on while it runs, so the offer checks read no account, no offer code and an empty cart. Coded and key-code offers, cart conditions and rules stay out; `new customer` in its `no_orders` mode is met.
- Before #747 the run read the requester's session: a manager's `?o=CODE` published the coded price until the next build.

## What differs per format?
- OpenAI: title, brand, a JPEG/PNG image, price; `is_eligible_search` true and `is_eligible_checkout` always false until the storefront API exists; seller URL/privacy/terms only when given.
- Google: brand optional; WebP/GIF images allowed; back order is `in_stock` (as in RSS); a pre-order: `book-launch-hunt.md`; `identifier_exists` "no" without GTIN and MPN; `product_type` = category trail; `unit-price-feeds.md`.

## How are files written?
- JSONL: an object a line, unescaped Unicode and slashes, invalid UTF-8 substituted. CSV by hand (RFC 4180 quoting, no fputcsv escape rules); TSV with tabs and line breaks turned into spaces. Lists comma-joined with `%2C` inside URLs; `variant_dict` cast to an object so numeric labels stay an object. Only filled columns are written; an empty feed keeps the header.
