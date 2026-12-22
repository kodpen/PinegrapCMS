---
name: design-template-wedding-reviews
description: Wedding template 2.1.0 (TR45): reviews with stars under every deposit and gift card, the footer's shop link with the shop on, its features
---

## What did 2.1.0 add?
- Product page (`shop.php`): `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page) in a `py-5 border-top` section `#reviews` right under `product_detail`, reading column, fading in (`_fx` fade on view). The wedding's `$comment_thread()` in review words, as the market's ([[design-template-market-reviews-favourites]]).
- No `email_page` on the product page: a page naming the comment e-mail must show no product (`tests/comments_widget_email_pages_test.php`).
- `features`: `commerce`, `forms`, since 2.2.0 `maps` ([[design-template-features]]). Version 2.0.3 → 2.1.0; the fourth highlight names the reviews.

## Where are the reviews reached from?
- Before 2.1.0 no shared part linked a shop page. The footer's For Couples column now carries "Deposits and Gift Cards" (`{{page:shop}}`) after My Enquiries, only with the shop ([[design-template-shop-answer]]) (`$shop_on` in `$footer`), so a site without the shop has no dead link. Header, date band and record pages still link no shop page.

## Which tests cover it?
- `tests/design_template_wedding_shop_test.php` (`test_wedding_shop_product_reviews`), `…_assembly_test.php` (version, features, `product_reviews` among the comment widgets, stars on the product page), `…_test.php` (`test_wedding_shared_parts_stand_without_the_shop`: the footer's one shop link only with the shop on).

Related: docs/memory/designer/design-template-wedding.md
