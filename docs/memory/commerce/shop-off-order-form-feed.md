---
name: shop-off-order-form-feed
description: Shop switched off: a classic Order Form page shows no RSS icon, writes no feed link in its head and answers ?rss=true with 404 (pg_shop_off_page_feed())
module: shop_switch
---

## What does an Order Form page's feed do while the shop is off?
- The page draws no RSS icon, writes no `<link rel="alternate">` for the feed, and `?rss=true` answers 404 with "No feed is available for …", as a page of a type without a feed.
- `pg_shop_off_page_feed($page_type)` (`includes/fn/shop_switch.php`) is the rule; `get_page_content.php` (icon, head link) and `get_page.php` (address) ask it. With the shop on nothing changes.
- Form list and calendar feeds do not depend on the shop.

## Why?
- #17806: the form itself drew nothing with the shop off, but its feed still listed every product of the page's group with its price. Test: `tests/shop_off_order_form_feed_test.php`.

Related: docs/memory/commerce/shop-off-classic-pages.md, docs/memory/designer/rss-feeds-hunt.md
