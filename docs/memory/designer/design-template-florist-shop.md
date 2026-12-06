---
name: design-template-florist-shop
description: Florist template 2.1.0 (TR30, #13499): the flower gift card as a gift card product, product reviews with stars, the Favourites page and its links, its features
---

## What did 2.1.0 add?
- The extra `gift50` (`FLORIST-GIFT-50`, Flower Gift Card) carries `'gift_card' => true` in `parts.php`; `shop.php` gives it the plain-text e-mail `$card_email` (code, amount with the currency sign as a character), so it is a gift card product: not shipped, not taxed ([[design-templates-catalog-and-look]]). The vase and the chocolates stay ordinary products.
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, the florist's `$comment_thread()` in review words) in a `py-5 border-top` section `#reviews` under `product_detail`, fading in (`$fade_in`). No `email_page` on the product page, as in the market.
- Page `favourites` (`$shop_page`: public, `requires` ecommerce, noindex, out of search and sitemap) with a page header and widget `wishlist` (starter, `login_page_id`, `shop_page_id`, 100 rows) in a fading section ([[wishlist-widget]]).
- `features`: `forms`, `commerce` ([[design-template-features]]). Version 2.0.3 → 2.1.0, a fifth highlight.

## Where is Favourites linked?
- Only while the shop is on (`ECOMMERCE`): the footer's For Customers column (`$shop_on` in `$footer`, a guest's way in) and the My Account menu (`__my_account_wishlist_url`, `$shop` in `account.php`). Every other shop page stays unlinked from the shared parts, so a site without the shop has no dead link.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. A gift card product already made from 2.0.x keeps its row (products are found again by SKU); the operator turns on Gift Card on the product screen.

## Which tests cover it?
- `tests/design_template_florist_shop_test.php` (`test_florist_shop_gift_card`, `…_product_reviews`, `…_favourites`), `…_assembly_test.php` (version, features, five highlights, the product thread with stars), `…_test.php` (Favourites only in the footer, with the shop on).

Related: docs/memory/designer/design-template-florist.md
