---
name: design-template-veterinary-reviews
description: Veterinary template 1.1.0 (TR14): product reviews with stars on the product page, its features (forms, commerce), why the walk-in queue is left out
---

## What did 1.1.0 add?
- Product page (`shop.php`, `requires => ecommerce`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; no `email_page` (a page naming the comment e-mail shows no product).
- Widget `product_reviews` (newest, threaded, `max_depth` 1, 10 a page) in a `py-5 border-top` section `#vt-reviews` right under `product_detail`, fading in (`_fx` fade on view); the template's `$comment_thread()` in review words. Only a buyer writes a review (`includes/fn/reviews.php`).
- No separate link: the reviews sit on the product page every shop card opens.
- `features`: `forms`, `commerce`, and `maps` since 1.4.0 ([[design-template-features]]). Version 1.0.3 → 1.1.0; the fourth highlight names the reviews.

## Why is the walk-in queue not on the site?
- As for the salon ([[design-template-salon-shop-map]]): `queue.php` needs `?place=<id>`, a template has no placeholder for a queue place and a fresh site has none, so any link would be dead. The PR names it under "Needs from the designer".

## Which tests cover it?
- `tests/design_template_veterinary_shop_test.php` (`test_veterinary_shop_product_reviews`, the widget list, `comment_` ids, the stars' SVG namespace not read as a year), `…_assembly_test.php` (version, features, the product thread in the comment-thread list and its Review label).

Related: docs/memory/designer/design-template-veterinary.md
