---
name: open-amount-donation-search-engines
description: A donation whose amount the visitor types (price 0) has no offers in the Product JSON-LD and no item in the catalog RSS feed; one with a suggested price keeps both
module: widgets_catalog
---

## What do search engines get for a donation with an open amount?
- A donation with no price (`pg_catalog_product_open_amount()`) has no price to name. Its Product block (`_pg_build_product_jsonld()`, Catalog Detail widget) has no `offers`; the shipping and return facts ride on the offer, so they go with it. The rest of the block (name, picture, category, rating) stays.
- The catalog feed (`?rss=true` of a Catalog or Catalog Detail widget page) has no item for it: `_pg_build_product_rss_item()` answers `''`, as a feed item may not go without `g:price`.
- Before, both said a price of 0.00, which reads as a free product.

## What does a donation with a suggested price get?
- Its offer and its feed item with that price, as any product. A free product that is no donation keeps its 0.00.

## Which column does it need?
- `products.selection_type`, in the column set both share (`_pg_catalog_rss_product_columns()`). A row read without it passes for a priced product.

## What about the classic pages and the product feeds?
- The classic catalog RSS (`get_page.php`) and the product feeds (`includes/fn/product_feeds.php`) leave every donation out.
- The classic catalog detail page's Product block (`get_page_content.php`) follows the same rule (#19822); its type comes from `get_catalog_item_from_url()`.

Tests: `tests/open_amount_donation_offer_test.php`, `tests/seo_head_output_test.php`.
