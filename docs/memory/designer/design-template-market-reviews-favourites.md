---
name: design-template-market-reviews-favourites
description: Marketplace template 1.1.0 (TR6): product reviews with stars under every product, the Favourites page and its links, the market's Google reviews under the home page's promises, its features
---

## What did 1.1.0 add?
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page) in a `py-5 border-top` section `#reviews` right under `product_detail`, before the questions ([[design-template-market-listings]]), with a fade-in (`_fx` fade on view). The market's `$comment_thread()` in review words, as the maker reviews.
- No `email_page` on the product page: a page naming the comment e-mail must show no product (`tests/comments_widget_email_pages_test.php`), as in the store.
- Page `favourites` (`$shop_page`: public, `requires` ecommerce, noindex, out of search and sitemap) with widget `wishlist` (starter, `login_page_id`, `shop_page_id`, 100 rows) in a fading section ([[wishlist-widget]]). Hearts come from the shop and product starters ([[commerce/wishlist-heart]]).
- `google_reviews` (home, explicit tree, no `requires`) after the promise row in the home page's "Promises" section: eyebrow "What buyers say", the rating, review cards (fade in), the Maps link and `__google_attribution`, all under `has_reviews` ([[google-reviews-widget]]).
- How it works' Reviews band says reviews go on the maker's page or under the piece bought.
- `features`: `commerce`, `forms` ([[design-template-features]]). Version 1.0.2 → 1.1.0, a fifth highlight.

## Where is Favourites linked?
- Only with the shop ([[design-template-shop-answer]]): the footer's Help column (`{{page:favourites}}`, a guest's way in; `$shop_on` of parts.php) and the My Account menu (`__my_account_wishlist_url`, `$shop` in `account.php`). A site without the shop has neither, so no dead link.

## Why no testimonials beside the Google reviews?
- The market has no sample testimonials; its reviews are the makers' and products' own threads. With Google Reviews not set up the widget draws nothing and the Promises section is as before.

## Which tests cover it?
- `tests/design_template_market_shop_test.php` (`test_market_shop_product_reviews`, `test_market_shop_favourites`), `…_assembly_test.php` (`test_market_assembly_google_reviews`, `test_market_assembly_favourites_links`, features, the product thread in the comment-thread list), `…_test.php` (Favourites only in the footer), `…_public_test.php` (its one widget).

Related: docs/memory/designer/design-template-market.md
