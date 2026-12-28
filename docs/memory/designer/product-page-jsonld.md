---
name: product-page-jsonld
description: What a product page writes in its JSON-LD (2026.11.0): picture and gallery, category, priceValidUntil, BreadcrumbList, Product beside a catalog list, og:type product
module: seo
---

## Which builders write a product page's Product block?
- The classic 'catalog detail' case of `get_page_content.php` and `_pg_build_product_jsonld()` (Catalog Detail widget). Both put the shared parts in with `pg_product_jsonld_apply_parts()` (`includes/fn/seo.php`); tests `tests/product_jsonld_parts_test.php`.

## What is the description?
- `pg_product_jsonld_description()`: the meta description, else the full description as text, in both builders; none: no `description`. Before, the classic page skipped the full description and both wrote the words "No Description".

## What is the image?
- `pg_product_jsonld_images()`: the product's picture, then its gallery (`products_images_xref`, read with `pg_product_more_images()` in the shop's order, `data/products-images-xref-columns.md`), each address once, only files every visitor opens and no placeholder tile (`pg_product_pictures_given()`). One address stays a string, several a list; none: no `image`.

## Where does category come from?
- `pg_product_jsonld_category()`: the group trail of `_pg_catalog_product_group_paths()` from the page's group: the widget's `product_group_id`, else the root group of the list page below. No group holding the product under it: no `category`.

## When is priceValidUntil written?
- Only when an offer price is the price shown, from that offer's `offers.end_date` (`pg_product_jsonld_price_valid_until()`; `get_discounted_product_prices(false, $offer_ends)` fills the end per product). The product's own price has no end: no `priceValidUntil`. Today plus a year was invented data and is gone.

## Where is the price of a product with a content?
- In `offers.priceSpecification`, not in `offers.price`: `commerce/unit-price-feeds.md`.

## What is the breadcrumb?
- Home > list page > product (`pg_product_breadcrumb_jsonld()`), a second script in the same Structured Data splice. The list page (`pg_product_list_page()`): a page with a Catalog widget whose detail page this is (or none picked while this is `pg_sw_auto_catalog_detail_page()`), or a classic catalog page naming it; picked by `pg_record_list_page_pick()`. A list on the home page is the home step. No list page: no breadcrumb.

## What does a page with a Catalog widget and a Catalog Detail widget write?
- An address naming one of the detail widget's products (`/<page>/<product address>`, `?pid=` on the bare page; `_pg_catalog_item_address_product()`) writes the Product block and breadcrumb in place of the `ItemList`. The page's feed stays the list's. Not on the home page.

## Which og:type has a product without a picture?
- `product`: `$pg_og_sw_product` marks a designed page that resolved a product, picture or not; such a page also keeps the automatic canonical address. Classic catalog detail pages were already `product`.
