---
name: assistant-screen-fill-product
description: The assistant fills Add Product and Edit Product: the variants and the pictures as fields of their own, fields behind a switch, what Undo brings back, what is never filled or made
module: assistant_panel, ecommerce
---

## What is filled on the product screen?
- Every field of the form `#pg_pb_form` the watch reads, by the ways of `assistant-screen-fill-writer.md`: groups and shipping zones (`multi`), search terms (`chips`), required product (`picker`).
- Two parts that are no plain field have a type and a key of their own: `variants` and `pictures` (`PARTS` in `assets/js/pg_assistant_fill.js`). Both go through `window.pgProductFill` (`assets/js/product_builder.js`, under "filled by an assistant"), which uses the builder's own `renderMatrix()`, `keptState()` and `takeKept()`; `variants_json` is written by the save alone.

## What does a variants value hold?
- `{axes: [{name, options}], rows: [{options, price, stock, sku, name, barcode, gtin, pictures}]}`; `ws_ai_fill_variants_value()` checks it, `put()` ticks the options, draws the table and types into the rows.
- An axis not named stays as it is, a named one gets exactly its options. A row changes only what it gives; one naming some of the options is for every variant with them, but a code, name, barcode or GTIN needs exactly one variant.
- At most 250 combinations (`WS_AI_FILL_VARIANTS`, `FILL_COMBINATIONS`). A price takes the panel's decimals as a money box does; a barcode must fit the shop's barcode type.
- The value is written whole or not at all. Other fields may move its rows afterwards (price, code), so `holds()` asks only what was given.
- Edit Product (`single`): one option an attribute, no rows; its price and stock are its own fields, so ids and links of a sold or synced variant are not touched.

## What about an attribute a product can have several of?
- No part of `variants`: its ticks are one `multi` field of their own (`commerce/product-attribute-several-goes-out.md`).

## Is a missing attribute or option made?
- No. Making one writes to the shop at once (`product_attribute_action.php`) and a fill saves nothing. The model is told which one is missing; the person adds it on the screen, or a card proposes the set.

## How are pictures given?
- The whole list, cover first: a file id, or the exact name. One already there stays as it is; another only if the picker's `resolve` answers `ok` for this person.

## What about a field behind a switch that is off?
- Stock behind Inventory Tracking is listed as "only with inventory = on" and written once the same fill has let it out onto the screen; else "the switch it belongs to is off". The model is not told what it holds. Only in `#pg_pb_form` (`behind()`).
- The SKU and name templates stand behind `variants`, the bundle discount behind `bundle_pricing` = sum.
- A folded part (Details, After the sale, Advanced) has no keys until the person opens it.

## What does "Undo" bring back?
- The options, their order, the rows, price rules and subscription boxes in one step (`back()`). A row the person changed since the fill keeps the whole variants field as it stands.

## What is never filled here?
- `grant_private_access`, `private_folder`, `private_days` and `membership_renewal` (`ws_ai_fill_keys_closed()`): they give the buyer access, and what an assistant may do is, in the owner's words, "not about security" (`plans/assistant-actions.md`).
- The image code, the bundle's products, the price rules and the Default Option.
- The stock count of an existing product unless the person asks for it: told to the model, not checked.

## Tests?
- `tests/assistant_screen_fill_product_test.php`.

Related: assistant-screen-fill.md, assistant-screen-fill-writer.md, commerce/product-builder-back.md
