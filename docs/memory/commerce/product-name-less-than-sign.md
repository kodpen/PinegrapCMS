---
name: product-name-less-than-sign
description: A product's name with a "<" ("Cable <5 m, red") is read with pg_product_title_text(), never strip_tags(); where it is used and what still cuts it
module: order_list
---

## How is a product's name turned into plain text?
- `pg_product_title_text()` (`includes/fn/order_list.php`): a text editor's tags go, any other "<" stays. `strip_tags()` drops the "<" and everything after it. The answer is unescaped: `h()` where it is printed.

## Where is it used?
- The Orders list, the packing screen, pick waves, stock moves.
- Marketplace Products and the repricing log (`mp_remote_products_shop_name()`, which also reads entities).
- The card of a new cart quote the assistant proposes (`ws_ai_store_cart_quote_text()`).

## What still cuts such a name? (#18241)
- `ws_change_record_name()` (`includes/workspace/changes.php`): the assistant's change cards, quick edit, scheduled actions.
- The Translations screen: `includes/translate/context.php` (the product a text belongs to) and `includes/translate/screen.php` (where a text is used, by code).
