---
name: product-form-uploads-hunt
description: Bug hunt of product form file uploads (2026-12-11): the field's checks, the cart saves, get_file.php's door, the sweep, order readers, API and CSV; the two faults fixed, what read clean
module: product_form_uploads
---

## What was read?
- `includes/fn/product_form_uploads.php`, `cart_action.php`, `shopping_cart.php`, `express_order.php`, `remove_item_from_cart.php`, `delete_order.php`, the product block and cache headers of `get_file.php`, the field editor's upload rule (`includes/forms/field_form.php`, `add_field.php`, `edit_field.php`), the order readers in `includes/fn/content.php`, the designer cart's blocks (`widgets_catalog.php`), the API's order answers, the orders CSV and the copy at completion (#15093).

## What was fixed?
- A new upload in the cart deleted the stored file before its answer was written, and a failed write (`db_q()` returns false) was not noticed: the shopper lost the old file, was told the new one was saved, and the new one stayed in Files with no answer. `pg_pfu_keep()` now writes first and takes the placed file back on failure (`product-form-upload-field.md`).
- The designer cart's text save deleted an answer still holding a file (the field had been a File Upload) without the file: it stayed in Files, out of reach of the sweep and the privacy erase. It now goes through `pg_pfu_remove_files_where()` (`cart-product-form-file-field.md`).

## What read clean?
- The allow-list on top of the blocklist, the size cap, `prepare_file_name()` neutralizing a blocked extension made by transliteration (`x.phťml.jpg` is stored as `x_phtml.jpg`), the line ownership checks of every save, `pg_pfu_access_verdict()`, the private cache header and no derivatives for attachments, the sandbox on .svg and .html, every line and order removal path, the sweep's recheck at the delete, e-mails naming the file only, the CSV formula guard, the copy into a created form.

## What was left?
- The designer cart's file input carries no `accept` list (the classic cart's does): the server refuses a wrong type after the upload. Left: the part's twin and binding are designer work.
- `pg_pfu_cart_save_file()` places a file for a field with no folder (0) where `pg_pfu_cart_save()` refuses; the field editor never stores 0.

## What was not tried?
- No database or browser run: the unit tests pin the call order of the fixed paths.

Related: commerce/product-form-uploads.md, commerce/product-form-upload-field.md, commerce/cart-product-form-file-field.md
