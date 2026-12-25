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
