---
name: product-name-less-than-sign
description: A product's name with a "<" ("Cable <5 m, red") is read with pg_product_title_text(), never strip_tags(); where it is used
module: order_list
---

## How is a product's name turned into plain text?
- `pg_product_title_text()` (`includes/fn/order_list.php`): a text editor's tags go, any other "<" stays. `strip_tags()` drops the "<" and everything after it. The answer is unescaped: `h()` where it is printed.

## Where is it used?
- The Orders list, the packing screen, pick waves, stock moves.
- Marketplace Products and the repricing log (`mp_remote_products_shop_name()`, which also reads entities).
- The card of a new cart quote the assistant proposes (`ws_ai_store_cart_quote_text()`).
- The Workspace's change cards, quick edit and scheduled actions: `ws_change_name_text()` (`workspace/workspace-change-card-names.md`). It uses the function for a `short_description` only; a name typed as plain text stays as it is.
- The Translations screen, for products and product groups: `pg_tr_owner_name()` (`includes/translate/screen.php`), in the list of texts and in the "Product: …" a translator reads (`includes/translate/context.php`).

## Does a screen still cut such a name?
- None known: the ones listed in #18241 are moved.

## And the page's title, og:title and meta description?
- `pg_sw_item_text()` (`includes/fn/seo.php`) reads them with `pg_text_without_tags()`: a "<" followed by no letter, "/", "!" or "?" is text, every tag goes. Before #23335 the page of "Cable <5 m, red" was titled "Cable" in the browser, in search results and in shared links, while its heading, its structured data and the preview on Edit Product had the whole name.
- `pg_text_without_tags()` is also what cleans a booking's name and notes (the booking widget) and the texts of Settings > Bookings (`pg_booking_settings_plain()`). The texts of an event read it too: its name and place in the mails about a change, its place on the tickets page and at the door (Ticket check-in).
