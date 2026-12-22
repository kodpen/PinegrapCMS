---
name: design-template-florist-shop
description: Florist template's shop: bouquets listed on public pages, renewing subscriptions and My Subscriptions, the gift card product, product reviews, Favourites and Track Your Shipment links, features
---

## Which products do the public pages list?
- 2.2.0 (#17523): `catalog_listing` widgets built by `$product_listing()` in `shop.php`, each `requires` ecommerce: `home_bouquets` (the favourites: `max_results` is their number, and they lead the group), `bouquet_catalog` (bouquets page), both on group `fl_bouquets` (All Bouquets, the same SKUs as the occasion groups), and `renewing_subscriptions` (subscriptions page).
- `$product_card`: picture, heart, price, lowest price of the last 30 days, Add to cart.
- The tree of `renewing_subscriptions` is the whole section with heading and lead, so no text about it is left without the shop.
- Trap: a button is `componentType` `btn` with `btnElement` `button`. With `button` as the type nothing is drawn and nothing is reported.

## How is a renewing subscription sold?
- Group `fl_subscriptions_renewing`, a product per plan (`FLORIST-SUB-<PLAN>-RENEWING`): the price of one delivery, `recurring` Weekly, Every Two Weeks or Monthly, without an end, not shippable (the address and day are agreed after the order). The prepaid three months stay beside it.
- My Account shows My Subscriptions (pause, resume, cancel) before My Orders under `has_subscriptions`.

## What did 2.1.0 add?
- The extra `gift50` (`FLORIST-GIFT-50`, Flower Gift Card) carries `'gift_card' => true` in `parts.php`; `shop.php` gives it the plain-text e-mail `$card_email` (code, amount with the currency sign as a character), so it is a gift card product: not shipped, not taxed ([[design-templates-catalog-and-look]]). The vase and the chocolates stay ordinary products.
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, the florist's `$comment_thread()` in review words) in a `py-5 border-top` section `#reviews` under `product_detail`, fading in (`$fade_in`). No `email_page` on the product page, as in the market.
- Page `favourites` (`$shop_page`: public, `requires` ecommerce, noindex, out of search and sitemap) with widget `wishlist` alone (starter, `login_page_id`, `shop_page_id`, 100 rows) in a fading section ([[wishlist-widget]]): the widget brings its own `h1` and container, so the page has no page header.
- `features`: `forms`, `commerce` ([[design-template-features]]). Version 2.0.3 → 2.1.0, a fifth highlight.

## Where are Favourites and Track Your Shipment linked?
- Only while the shop is on (`ECOMMERCE`): the footer's For Customers column (`$shop_on` in `$footer`, a guest's way in; `track_shipment.php` too) and the My Account menu (`__my_account_wishlist_url`, `$shop` in `account.php`). Every other shop page stays unlinked from the shared parts, so a site without the shop has no dead link.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. A gift card product already made from 2.0.x keeps its row (products are found again by SKU); the operator turns on Gift Card on the product screen.

## Which tests cover it?
- `tests/design_template_florist_shop_test.php` (`test_florist_shop_gift_card`, `…_product_reviews`, `…_favourites`), `…_assembly_test.php` (version, features, five highlights, the product thread with stars), `…_test.php` (Favourites only in the footer, with the shop on); the listings and renewing products in `design_template_pharmacy_ferry_coworking_florist_test.php`.

Related: docs/memory/designer/design-template-florist.md
