---
name: product-picture-copy-into-files
description: The products list's view "Picture on another site" and its button "Copy into Files": how outside picture addresses go on the waiting list in portions, what a product shows meanwhile, failures
module: product_picture_copy
---

## What does the view "Picture on another site" hold?
- Products whose cover (`products.image_name`) or gallery (`products_images_xref`) is an address of another site: `pg_product_outside_picture_where()`, the SQL side of `pg_product_picture_outside()`. Bundles, variants and the Recycle Bin are treated as in "On Sale Without a Picture"; the product need not be on sale.
- It is always a view (`outside_picture_products` in `pg_product_list_filters()`); `'offered' => 'while_any'` only keeps it out of the menu while it is empty (`pg_product_list_filter_offered()`).
- Why always a view: an unknown name falls back to All Products, so a page left open with "Select all" pressed would let Delete Selected reach the whole shop once the last picture was copied.

## What does "Copy into Files" do?
- `copy_product_pictures.php` puts the addresses on the waiting list of `product_picture_fetch.php`; the general job fetches them. The rights are those of Modify Selected; no column or table was added.
- An address of this kind is a slot with `'copy' => 1`: it has no place in the order an import asked for. Its file replaces the address wherever the product shows it, written with http, https or `//` (`pg_product_picture_fetch_swap()`).
- One address in several products is one file (`import_items`, import 0). A full address of the site's own file is answered with that file, not fetched.

## What does the product show meanwhile, and after a failure?
- The old address until the file is stored, and for good when the fetch fails (404, a page named .jpg). The notice above the list names the product, the address and the reason; "Try again" keeps the slot a copy.
- A picture taken off the product by hand while it waits does not come back.
- A second press leaves what waits as it is and says how many waited; a failed address is asked again.
- An import that names pictures for the product keeps the waiting copies of addresses the product still holds.

## How does "Select all" take a large shop?
- `pg_product_pictures_copy_portions()` reads 500 products at a time by `products.id > after` with the list's own query. At its time budget (15 s, less when PHP's limit is near) what is left stays in the session and the address opens itself again.
- `products_images_xref` has no index on the product, so a portion reads its gallery with one query. 12,002 products took about 2 s on a sandbox.

## Why is the button missing?
- Without PHP's cURL extension, or before the update's steps have run, it is not drawn and a warning above the list says why (`pg_product_pictures_copy_refusal()`).

## Can the API or the assistant start it?
- No; only the products list does.

## Where are the tests?
- `tests/product_picture_copy_test.php`. A sandbox try needs a picture server on https at a public address: the fetch refuses private ones and turns http into https.
