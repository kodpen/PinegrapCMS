---
name: bound-picture-empty-address
description: A widget picture whose bound address comes out empty (a checkout cart line with no product image) shows the no-image picture; where the renderer answers it (#12785)
module: image
---

## What does a bound picture with no address show?
- The no-image picture (`assets/images/no-image.svg`, `no-image-placeholder.md`), on the designed checkout (Express Order widget) as on the cart page. Before (#12785) the checkout's cart line wrote `<img src="">` for a product with no image and the browser drew its broken glyph in a 64 px bordered box.

## Why was only the checkout broken?
- Its line picture is a `semantic` node with the tag `img` and `_bindings` `src => __item_image` (`widgets_express_order.php`), not the designer image. The image case of `_render_content_html()` wrote the fallback pair; the semantic case wrote the bound `src` alone, so an empty value and a failed load had no answer.

## Where is it answered?
- Where the page is drawn, so pages saved with the old tree are covered too: the semantic case writes `data-pg-fallback` (`pg_img_no_image_url()`) and `onerror` (`pg_img_fallback_handler(true)`) on an `img` whose `src` holds a `^^token^^`. An `onerror` written in the Attributes panel stays the author's and gets no fallback.
- The token is filled in after drawing, per row. On every system widget's page output, `pg_img_empty_src_fallback()` (`includes/fn/image.php`) gives an `<img>` with an empty `src` and a `data-pg-fallback` that address and removes the attribute. It runs before `pg_img_responsive_html()`; not in an e-mail, which takes no SVG.
- A picture that fails to load still swaps by the handler. An unbound semantic `img` (imported markup) is written as before.
- Tests: `tests/checkout_item_no_image_test.php`.
