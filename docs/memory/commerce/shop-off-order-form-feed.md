---
name: shop-off-order-form-feed
description: Shop switched off: a classic Order Form, Catalog or Catalog Detail page shows no RSS icon, writes no feed link or product data in its head and answers ?rss=true with 404 (pg_shop_off_page_feed())
module: shop_switch
---

## What do the feeds of the classic shop pages do while the shop is off?
- Order Form, Catalog and Catalog Detail: the page draws no RSS icon, writes no `<link rel="alternate">` for the feed, and `?rss=true` answers 404 with "No feed is available for …", as a page of a type without a feed. The same at a product group's address under the page.
- `pg_shop_off_page_feed($page_type)` (`includes/fn/shop_switch.php`) is the rule; `get_page_content.php` (icon, head link, head data) and `get_page.php` (address) ask it. With the shop on nothing changes.
- Form list and calendar feeds do not depend on the shop.

## What does the head of a Catalog or Catalog Detail page say while the shop is off?
- No structured data of products: ItemList, Product with its Offer, and the product's breadcrumb are built in the branch that prepares the feed link, so the same check closes them.
- The page's own title and description, not those of the product or product group in the address; `og:type` is `website`, and the share picture is the site's default.
- The page still answers 200 at a product's address, with its own texts and no item.

## And a page built in the visual editor?
- The same (#18362). `_pg_find_system_widget_on_page()` finds no widget whose feature is off (`pg_sw_feature_off()`), so the feed, the head's link and structured data, the page's item (`pg_sw_page_item()`: title, description, share picture, `og:type`) and the site map all leave the product or group out. Its address answers 404, as the widget draws nothing.

## What else lists products without a sign-in?
- The site map lists no product or product group address while the shop is off (`get_sitemap_info.php`), and the site search finds none (`get_search_results.php`). The product feed files of Settings are not written, and `feed.php` answers 404 (`product-feeds.md`).

## Why?
- #17806, PR #18193: the form itself drew nothing with the shop off, but its feed still listed every product of the page's group with its price.
- #18195: the Catalog pages did the same, and their head still named the products and a price. Test: `tests/shop_off_order_form_feed_test.php`.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/designer/rss-feeds-hunt.md
