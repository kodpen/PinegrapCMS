---
name: order-reference-code-link
description: How the cart, quote and express order pages read the ?r= / ?reference_code= saved-cart link (one string, list = not given), and the order history screens' translated messages.
---

## Which parameter carries a saved cart's reference code?
- `?r=` (current links) or the older `?reference_code=`, `r` first. `retrieve_order_reference_code()` in `pinegrap/retrieve_order.php` returns the first one that is a non-empty string, else `''`.
- `get_shopping_cart.php` and `get_express_order.php` (cart, quote and express order pages) call `retrieve_order()` only when that reader returns a code; `retrieve_order()` uses the same reader.
- The designer cart and express order widgets restore the cart in `_eo_restore_cart_from_reference_code()` (`includes/fn/widgets_express_order.php`); it reads only `?r=` and returns on a list or a non-alphanumeric value.

## Which language does the link shown to the visitor open?
- The language of the page it is shown on: `_eo_saved_cart_url()` (cart and express order widgets) starts at `_pg_sw_page_base()`, so `/fr/cart` shows `/fr/cart?r=CODE`. Before #17918 it was `/cart?r=CODE`, the site's own language. The text is a finished address with the host, which the translation's link pass leaves as it is.
- The older `get_shopping_cart.php` and `get_express_order.php` start there too, in the system layout and in `$retrieve_order_url` for a custom one. On `PATH` the page's link pass corrected only the `href`: the address a visitor read and copied had no `/fr/`.

## What if that language is switched off later?
- `/fr/cart?r=CODE` goes on to `/cart?r=CODE` with a 302 (the language may come back): `router_closed_language_cart_link()` in `router.php`, the address read by `pg_lang_closed_cart_link()` (`includes/fn/language_redirect.php`). It answered 404 before.
- Only with a code in the address, only when the page exists, and never when a page is named `fr/cart` or `fr`. Any other address of a closed language stays a 404.

## What happens with a list or a missing parameter?
- A list (`?r[]=x`, `?reference_code[]=x`) counts as not given: the page is the same as without it, apart from `send_to` echoing the URL. With `?r[]=x&reference_code=CODE` the code is used.
- Before PR #472 a list stopped the page with an error page (500, `mysqli_real_escape_string()` got an array), and a link with only `?reference_code=` wrote two "Undefined array key r" warnings. Normal links (`?r=CODE`, unknown or completed codes) render exactly as before.

## Which language do the order history screens print?
- `order_history_retrieve_order.php`, `order_history_reorder.php` and `order_history_delete_order.php` pass every message through `lang()`: "Query failed.", the reorder notices ("A new order has been created…", "Your previous order has been saved…") and "The order has been deleted.". Before PR #472 these printed English on Turkish sites.

Tests: `tests/order_reference_code_test.php`, `tests/cart_checkout_page_language_test.php`, `tests/language_redirect_test.php`, `tests/router_redirects_test.php`. Related: docs/memory/core/request-parameter-arrays.md
