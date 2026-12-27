---
name: page-cache-cart-forms
description: Add to Cart, back-in-stock and currency forms on a page of the page cache (PR #21797): which forms are marked, the small page "One more step" without scripts, form.submit() of the currency list
module: cart_press_again, page_cache_forms
---

## Which shop forms does the page cache keep?
- While `page_cache_forms` is on these carry `pg_form_values_mark('cart')`: the card's Add to Cart form (Catalog widget), the product page's form (Catalog Item View), its back-in-stock form and the currency form (`pg_sw_currency_form_html()`).
- An event page's Reserve button, its ticket kinds and its waiting line too: `page-cache-event-address.md`.
- The currency form of a cart or checkout is marked too; those pages hold other tokens, so they stay out. "Stop waiting" is drawn from the session and is not marked.
- A new form that needs the token alone: its script into the kind `cart` (`pg_form_values_kinds()`), the mark into its tag, its file into `test_page_cache_forms_renderers_that_mark()`.

## What does Add to Cart answer without scripts, or when the values did not come?
- `pg_cart_press_again()` (`includes/fn/cart_press_again.php`), before `validate_token_field()`: nothing is added, no order is made. A small page "One more step" names the product, the options chosen and the quantity, with one button.
- The post is answered with a 303 to `catalog_detail.php?press_again=<key>`, read with GET, so Back from the cart finds the page again (the answer to a post ended on the browser's error page). What was posted waits in the visitor's own session (`software.cart_press`, the last five, at most 64 KB each); the address holds only the key. Without cookies that address ends on the usual refusal.
- Its form carries every posted field, lists too, with a fresh token and without `pg_kept`; no password, no card. A chosen file cannot come along, and one sentence says so.
- The product is found as `catalog_detail.php` finds it: options chosen without a script decide over the hidden `product_id`. No product, one switched off or one closed to the visitor: back to the page with the sentence a normal press gets, so a closed product is not named.
- Its answer is `no-store` and `noindex`.

## How does a small page get the site's design?
- `pg_small_page_answer($title, $html)` draws the site's error page around an empty place (`pg_sw_error_place()`; the error widget prints it and none of its blocks) and puts `$html` there after the drawing. A page's text is run through PHP and its markers, so what a visitor posted must never be drawn.
- A site without an error page gets the plain frame of the sign-in screens.

## What do the other two scripts do?
- `stock_notify.php` and `update_currency.php` draw the page afresh (`pg_form_values_again()`). The e-mail address typed is back in its box (`pg_stock_notify_typed_email()`), the visitor stays at the variant asked for. The currency list shows the one in force and is chosen again.
- A script's request to `stock_notify.php` (JSON) is refused with 403 as before.

## Why does the page's script replace form.submit()?
- The currency list sends itself with `onchange="this.form.submit()"`, which fires no submit event: on a slow line the form would go without its token. `pg_form_values.js` holds that call as it holds a press.

Tests: `tests/cart_press_again_test.php`, `tests/page_cache_forms_script_test.php`. Related: docs/memory/platform/page-cache-form-values.md, docs/memory/designer/error-page-widget.md
