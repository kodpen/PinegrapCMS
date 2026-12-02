---
name: tiktok-shop-search-products
description: How the TikTok Shop connector reads Search Products by seller SKU: every page by next_page_token up to ten, why (a deleted product keeps its SKUs), who uses it
module: tiktok_shop
---

## How is Search Products read?
- `mp_tiktok_shop_search_products()` (`connectors/tiktok_shop.php`): `POST /product/202502/products/search` with `seller_skus` in the body, `page_size` 100 and `page_token` in the query, every page by `next_page_token` (`pg_tiktok_shop_next_page_token()`, `includes/fn/tiktok_shop.php`) up to `PG_TIKTOK_SHOP_SEARCH_PAGES` (10). A token handed back unchanged stops.
- A failed page fails the whole read with that page's answer; what the earlier pages held is not used.

## Who reads it?
- The listing, to find the product an earlier send made (`tiktok-shop-listings.md`); the listing read, a hundred codes a read; the stock and price batch, a hundred codes a read, which waits its second between pages as between writes (`tiktok-shop-stock-price.md`).
- A deleted product is skipped by each of them; the first other product holding a code wins.

## Why every page?
- A deleted product keeps its seller SKUs, so a hundred codes can match more than a hundred products. Until the TikTok Shop bug hunt (2026-12-02) only the first page was read: a code whose live product was on page 2 was refused as "not listed on TikTok Shop yet", read as unknown, or a second product was created for it.

## What is not verified?
- Whether TikTok's default status filter answers deleted products at all; the fixtures `products-search-page-1.json` (a deleted product and a token) and `products-search.json` follow its documentation. Tests in `tests/tiktok_shop_listings_test.php` and `tests/tiktok_shop_stock_price_test.php`.
