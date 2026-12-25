---
name: panel-draws-no-deleted-picture
description: Which panel lists ask the File Manager before they draw a product's picture, so one whose file was deleted shows the icon and no broken image, and how a list asks once for all its rows
module: product_own_picture, pick_waves, pack
---

## How does a panel list draw a product's picture?
- It passes `products.image_name` through `pg_product_picture_shown()`; a name whose file was deleted (`product-picture-deleted.md`) comes back empty and the screen draws the icon or the empty place it has for a product without a picture.
- A list reads the names of all its rows once, with `pg_product_pictures_read()`, and hands the answer to each row: never a query a row.
- A picture in a private folder and an address on another site are drawn as before.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/ui/deleted-picture-fallback.md
