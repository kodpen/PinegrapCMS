---
name: storefront-draws-no-deleted-picture
description: How a page of the shop draws a product's picture whose file was deleted: as a product without a picture, asked once a page (#20405)
module: product_own_picture
---

## How does a page of the shop draw a product's picture?
- As a product without a picture when the file is gone from the File Manager (`product-picture-deleted.md`): the page asks once for all its products, with the functions of `includes/fn/product_own_picture.php` the panel's lists use.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/commerce/panel-draws-no-deleted-picture.md
