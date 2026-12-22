---
name: design-template-photo-gift-cards-reviews
description: Photography Studio template 2.1.0 (TR39): the gift vouchers as gift card products, star reviews on the product page, the footer's Gift Vouchers link, its features
---

## What did 2.1.0 add?
- The two gift vouchers (`PHOTO-GIFT-150`, `PHOTO-GIFT-400`, `$gift_vouchers` in `parts.php`) are gift card products (`'gift_card'`, `_pg_tpl_gift_card_columns()`): the recipient's plain-text e-mail carries `^^code^^`, the currency sign written as a character ([[design-templates-catalog-and-look]]). The deposits stay plain products.
- The vouchers page, the Details lines and the order receipt say the code comes by e-mail when the order completes and is entered at the checkout of a shoot deposit, or named in the booking request.
- Product page: `comments` with `rating`, label Review, signed in, published at once, `notify_email` `{{site_email}}`, no `email_page`; widget `product_reviews` (newest, threaded, max_depth 1, 10 a page, the template's `$comment_thread()` in review words) in a `py-5 border-top` section `#reviews` under `product_detail`, fading in on view.
- `features`: `forms`, `commerce`, since 2.2.0 `maps` ([[design-template-features]]). Version 2.0.3 → 2.1.0, a fifth highlight.

## Where are the vouchers linked?
- The footer's For Clients list, "Gift Vouchers" (`{{page:vouchers}}`), only while the shop is on (`$shop_on` in `$footer`); the header still links no shop page, so a site without the shop has no dead link.

## What happens to sites made from an older version?
- Nothing: an installed design is never changed. Products are found again by SKU, so a site that already has the vouchers keeps them as plain products; the operator switches Gift Card on in the product.

## Which tests cover it?
- `tests/design_template_photo_shop_test.php` (`test_photo_shop_vouchers_are_gift_cards`, `test_photo_shop_product_reviews`), `…_assembly_test.php` (`test_photo_assembly_features_and_vouchers_link`, the product thread in the comment-thread list), `…_test.php` (the vouchers link only with the shop).

Related: docs/memory/designer/design-template-photo.md
