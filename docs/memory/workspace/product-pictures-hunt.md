---
name: product-pictures-hunt
description: Bug hunt (2026-12-28) of the pictures an assistant gives to products and of products without one: placeholder tiles sent to feeds and marketplaces, letters' case, a tile left on, what read clean
module: product_placeholder, product_own_picture
---

## Which area was read?
- `includes/workspace/bulk_pictures.php`, `ai_product_pictures.php`, the picture part of `bulk.php`, `includes/fn/product_placeholder.php`, `product_own_picture.php`, the list filter and the notices, and every place that sends a product's pictures out (PR #22609).

## What was fixed?
- A placeholder tile went out as the product's picture: feeds, RSS, marketplace listings, Mailchimp, JSON-LD and the share picture. Now left out, the first real picture in its place (`product-placeholder-picture.md`).
- JSON-LD left out a picture whose file name was stored in other letters' case than its file.
- A pictures card compared names letter by letter while the database does not: `Shirt.JPG` on the product and `shirt.jpg` on the card became two pictures.
- A pictures card refused a product whose real picture was there already beside its tile, so the tile stayed the main picture; `match_product_pictures` left such a product out.

## What read clean?
- Pairing by SKU: one SKU beginning another, letters, separators, order, two products that fold alike.
- The limit of 100, a row left out, the same card applied twice, Undo of a single change, a replace after the pictures changed.
- The tile's words: long, empty, quoted and right-to-left names; a tile dropped when its product is not made.

## What was left?
- The product editor, a single change and the API write the list a person gives, tile and all: the tile is shown in the shop only.
- A duplicated product keeps the tile that names the first one.

Related: docs/memory/workspace/product-pictures-card.md, docs/memory/workspace/product-placeholder-picture.md, docs/memory/commerce/product-own-picture.md
