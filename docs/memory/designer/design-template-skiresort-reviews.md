---
name: design-template-skiresort-reviews
description: Ski Resort template 1.1.0 (TR43): guests' reviews with stars under every pass and rental product, the resort's Google reviews on the home page, its features
---

## What did 1.1.0 add?
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, `requires` ecommerce) in a `py-5 border-top` section `#skr-reviews` right under `product_detail`, fading in (`_fx` fade on view). The template's `$comment_thread()` (cards.php) in review words: "Guest reviews", "Review this product".
- Only a buyer of the pass or rental writes one (`includes/fn/reviews.php`, [[commerce/product-reviews-verified]]).
- No `email_page` on the product page: a page naming the comment e-mail must show no product (`tests/comments_widget_email_pages_test.php`).
- `google_reviews` (home, explicit tree, no `requires`) in a wrapper `div` "Google Reviews" between the coming events and News: a `py-5 border-top` section the widget draws whole, eyebrow "What skiers say", the rating, review cards in the template's `card … psk-lift` whose row rises (`$rise`, slide-up with stagger), the Maps link and `__google_attribution`, all under `has_reviews` ([[google-reviews-widget]]).
- `features`: `forms`, `commerce`; `maps` since 1.2.0 ([[design-template-features]]). Version 1.0.3 → 1.1.0, a fifth highlight.

## Why no new menu or footer link?
- The product page is reached from the listings of the home, passes, rental, buy passes and rental shop pages; the shared parts link one shop page, the footer's Gift Cards, only while the shop is on.
- The Google reviews stand on the home page, which every page's header links; with Google Reviews not set up nothing stands there.

## Which tests cover it?
- `tests/design_template_skiresort_reviews_test.php`: the product page's comments and reviews section, the Google Reviews widget through `tests/helpers/template_threads.php`, features and version. The shop, public and assembly tests list the two new widgets; review form fields keep the Comments widget's `comment_` ids.

Related: docs/memory/designer/design-template-market-reviews-favourites.md, docs/memory/designer/design-template-bookshop.md
