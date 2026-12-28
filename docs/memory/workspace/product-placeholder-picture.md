---
name: product-placeholder-picture
description: A product's placeholder picture (AP3): placeholder: true in a bulk row, the tile with the product's name drawn by the server, the public folder "Product placeholders", what is refused
module: product_placeholder
---

## What is it?
- A plain grey 1200 x 1200 PNG with the product's name in the middle, for a product with no picture yet. Drawn by the server through `includes/fn/image_draw.php`; the module is `includes/fn/product_placeholder.php`, loaded by `includes/workspace/bulk.php`.
- The words: Product Name, else Product ID / SKU when the name is empty or in letters the server does not draw (Arabic, Chinese, emoji), else a tile without words. At most 5 lines, the last cut with an ellipsis.

## How is one asked for?
- `placeholder: true` in a bulk row of new products (`workspace-bulk-create.md`), in place of `images`. It is no field of the product: `ws_bulk_create_fields()` takes it off before the single create's check and writer. One product with a placeholder is a bulk card of one row.
- Pinegrap AI adds none on its own: it offers the choice and the card says "a placeholder picture" on the row.

## How is a picture known to be a placeholder?
- By its folder: a file in "Product placeholders" (`PG_PRODUCT_PLACEHOLDER_FOLDER`, not translated) directly under the top folder, outside the Recycle Bin; `pg_product_placeholder_folder_id()`, 0 while there is none. No mark is stored: moved out of the folder it is a picture as any other; a renamed folder is no longer the placeholders' and a new one is made.
- `pg_top_folder_named()` (`includes/fn/files.php`) finds or makes it, public; the "Products" folder of a talk's picture uses it too.

## When is it made?
- As the row is written: after the row's place is saved and before the product is made. A drawing that fails refuses the row; a product that is not made takes its file away again (`pg_product_placeholder_drop()`). A card applied again or carried on never draws a row twice.
- The file is `<SKU>-placeholder.png`, with an audit line of its own.

## What is refused?
- `pg_product_placeholder_refusal()`, asked when the card is proposed and again at the write: a server that does not draw (no Imagick, its check failed, or drawing is paused), and a person who may not add files to the folder (to the top folder while it is not made yet). At the write only that row fails.

## Where is it shown, and where not?
- The shop draws it: lists, the product page, the cart.
- It never leaves the shop as the product's picture: product feeds, catalog RSS, marketplace listings, Mailchimp, the page's JSON-LD and the share picture (`og:image`) leave it out and give the product's first real picture, or none (`pg_product_pictures_given()`, `pg_shop_picture_given()`). A new place that sends pictures out asks these.
- The API's `images` names it, as a client writes the list back.
- A pictures card takes it off when a real picture comes (`product-pictures-card.md`). In the product editor, a single change and the API the person's list is written as given.

## Which trap was met?
- The renderer centres lines within the widest line, not within the layer's box: a one-line name stood at the left. The box is as wide as the widest line and is put in the middle itself. A rect without `fill: solid` is drawn as an outline.

## Tests?
- `tests/product_placeholder_test.php`, `tests/shop_deleted_pictures_test.php`.

Related: docs/memory/workspace/workspace-bulk-create.md, docs/memory/workspace/assistant-product-guide.md, docs/memory/platform/image-server-draw.md
