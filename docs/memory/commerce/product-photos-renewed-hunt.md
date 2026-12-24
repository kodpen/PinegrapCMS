---
name: product-photos-renewed-hunt
description: Bug hunt (PR #19327), a shop renews all its product photos: broken uploads, gone pictures in feeds and marketplaces, original names in the import, stale small pictures
module: product_pictures, product_feeds
---

## Which situation was followed?
- A shop renews every product photo: 120 files in one go (large, turned by a phone, see-through PNG, names with spaces, Turkish letters and capitals, two broken), put on products by hand and by the import file's `image_name` column, the old ones deleted.

## What was wrong and is so now?
- **A deleted picture went out.** Deleting a file leaves its name on the product. The shopping feeds and the marketplace listings sent its address, which answers 404, and the listing is rejected. `pg_product_pictures_keep_open()` (`includes/fn/product_pictures.php`) now leaves out every name visitors cannot open (gone, in the Recycle Bin, in a private folder). With the cover gone, the first other picture leads; with none left, a marketplace says the product has no picture.
- **The feeds' gallery** was sorted by file name; it now has the order saved on the Pictures card.
- **A broken picture was taken as a good one.** `upload_files` refuses a file that is no picture or a JPEG or PNG that stops before its end (`pg_picture_broken_split()`), names it on its tile without Try Again, and stores the rest. A JPEG's end mark is looked for after its picture data: a camera's preview has one of its own.
- **The import did not find a photo by its original name:** `Ürün Çekimi 1.JPG` is stored as `Urun_Cekimi_1.JPG`. The exact name is tried first, then `prepare_file_name()` of the cell.
- **The import could show one picture twice:** a new main picture that was among the product's other pictures leaves them (`pg_products_import_picture_leaves_gallery()`).
- **Small pictures stayed old after a replacement under the same name**, and loaded at full size: ERP line tables, the counter sale, the dashboard's best sellers, the product list's printed label. They use `pg_file_page_address()`, all but the label with `pg_image_panel_thumb_url()`.

## What was read and is right?
- Resizing, the phone's rotation, see-through PNG, names on upload (`explorer` and product screen), duplicating a product's gallery in its order.

## What is left?
- Issue #19338: designed product pages, RSS feeds and JSON-LD sort a gallery by file name; the product screen's label and the order print use the bare name.
- The SEO check "Product image is set" and the "On Sale Without a Picture" list count a gone file as a picture (`product-own-picture.md`).

Related: docs/memory/commerce/product-own-picture.md, docs/memory/ui/picture-tiles-card.md, docs/memory/commerce/product-file-every-week-hunt.md, docs/memory/commerce/product-variants-hunt.md
