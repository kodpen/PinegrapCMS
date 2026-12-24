---
name: file-replaced-same-name-hunt
description: Bug hunt of a file or picture replaced under its name (2026-12-23): documents, CSS backgrounds, posters, panel thumbnails, turned pictures; read clean, left
module: asset_version, picture_file_actions
---

## Which area and files?
- A price list, logo, product or hero picture, video or download changed for a newer one under the same name, followed to every place that showed the old one: `includes/http_range.php`, `pg_version_assets()` (`includes/fn/asset_version.php`), the panel's lists, the picture menu.

## What was fixed?
- A PDF, Word, Excel or zip was answered `max-age=604800`: a returning visitor opened the old price list for up to a week. It is `no-cache` at its bare address now (`get-file-script-revalidate.md`).
- `pg_version_assets()` stamped only `src`, `href` and `srcset`: a hero background in a `style` attribute or `<style>` block, a video's `poster`, and an address with a `#fragment` kept the old picture (`designer/stored-picture-stamp-output.md`).
- The panel search, product picker, All Design Files, Pick Wave, task products, Workspace pins and Marketplace Products drew the old thumbnail (`panel-picture-change-stamp.md`).
- A picture turned from the picture menu or with the File Manager's Rotate stayed unturned in the other languages until the daily sweep.
- A record's document replaced on Edit Submitted Form by one of the same name was stored as `name[1].pdf` and the first address answered 404: the new file takes the freed name (`pg_submitted_form_upload_take_name()`, #19309). Sent under another name it has its own address. The API's update and the designer's Preview still give a new name.
- Tests: `tests/replaced_background_stamp_test.php`, `replaced_product_picture_test.php`, `replaced_picture_languages_test.php`, `get_file_script_cache_test.php`.

## Which places followed later (#18550, #18525, #18526)?
- The variant payload, the `get_product` answer and the classic product page's script; the packing screen; the Catalog Manager's product and group cards.
- The image cell of the product lists (All Products, Duplicate Products, the products of a group) and the pictures it opens: `pg_product_image_cell_content()` in `includes/fn/ecommerce.php`; the picture of the variant sets list (`variant_set_list.php`); the line pictures of View Order. The address reads the file's change time from the disk, no query a row.
- A `url()` inside an uploaded `.css` file (`designer/stored-picture-stamp-output.md`).

## What read clean?
- Deleting the old file for good after the new one is up: the bin parks the old file under its own name, so the new file is not touched.
- The page cache after a change; the site icon and the app's icons (their stamp is from name, time and size); srcset of a narrower new picture; smaller copies (their signature holds the time); a contact's picture; the stored width and height after an upload, a turn or Optimize.
- The plain addresses in feeds and share cards: kept as they are.

## What is left?
- The picture on a product label (`productImageSrc` in `includes/fn/product_list.php` and `product_builder.php`).
- The Artifact Canvas pickers give bare addresses: a stamp there would be stored in the canvas document.
- A short link to a file follows the file's record, so after a delete and a new upload it still names the old one.
