---
name: panel-draws-no-deleted-picture
description: How a panel list draws a product's picture whose file was deleted: pg_product_rows_pictures_shown() asks the File Manager once for all rows and the list keeps its icon; which lists ask (#20378)
module: product_own_picture, picker_products, product_list, ws_task_files
---

## How does a panel list draw a product's picture?
- It passes its rows through `pg_product_rows_pictures_shown($rows, $key = 'image_name', &$more_images = null)` before it draws them. A name whose file is gone (`product-picture-deleted.md`) comes back empty, and the list draws the icon or the empty place it has for a product without a picture.
- A picture in a private folder, a placeholder tile and an address on another site are drawn.
- A new list that draws `products.image_name` or `product_groups.image_name` does the same; `tests/panel_list_pictures_test.php` names the lists.

## How many queries does it cost?
- Two for up to 200 names, two more for each further 200, none when no row has a picture of this site. Never one a row: a loop that reads its rows one by one collects them first.
- View Order reads the names of the whole order once (`pg_product_pictures_read()`), as its lines are read recipient by recipient. Out of stock and Running low on the dashboard are asked together the same way.

## What about the product's other pictures?
- The lists with the picture viewer (products list, Add / Edit Product Group) give `pg_product_more_images()` too: gone ones leave the viewer, and the first that is there stands in for a gone cover, so the product keeps a picture there. The lists that read the cover alone show the icon for it.

## Which lists ask?
- Pick list of a wave, Pack, View Order, an ERP document's lines, the ERP product search (typed, barcode, by ids), Add Local Order's cart, the dashboard's best sellers and out of stock products, Catalog Manager (groups and products), the products list, Variant Sets, Duplicate Products, Add / Edit Product Group, a task's product picture, the product picker, Marketplace Products, the panel's search box.
- Not Print Order: it builds a product picture and never prints it.

## What was the symptom?
- Each drew the stored name, so the browser asked for a file that is gone and showed a broken picture (#20373). The counter sale's cart and the out of stock products looked for the bytes on the disk (`is_file()`), which let a file in the Recycle Bin through.

Related: docs/memory/commerce/product-picture-deleted.md, docs/memory/ui/deleted-picture-fallback.md
