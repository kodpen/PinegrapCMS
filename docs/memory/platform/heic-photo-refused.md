---
name: heic-photo-refused
description: A HEIC phone photo is refused with what to do at the doors that take pictures alone (product pictures, form image fields, editor Image dialog, picker, launch summary); read from its bytes
module: image, picker, editor, launch_summary
---

## Why is a HEIC photo refused where a picture is asked for?
- Only Safari shows HEIC, and the image engine does not read it: it was stored as sent and stood on the shop or the page as a broken picture. An iPhone also sends one named `image.jpg`, which passed the checks that read the name.
- Doors that take any file (Files, the editor's Link dialog, a form's upload field that is no image field) keep taking it: there it is a file to download. The File Manager's upload says so on the file's line, and says it too of a JPEG whose end is missing (`pg_explorer_upload_picture_warning()`, read before the image engine writes the photo again, #19056).

## How is it told, and what does the person read?
- `pg_image_bytes_heic()` reads the `ftyp` box: a heic, heix, hevc, mif1 or msf1 brand and no avif/avis one (an AVIF picture names mif1 too). `pg_image_file_heic($path)` reads a file's first 64 bytes.
- `pg_image_heic_refusal($name)` is the one sentence: what it is, save it as a JPEG, and the iPhone's "Most Compatible" setting. A new picture door uses both.

## Which doors ask?
- A form's image field, on the site and on Add / Edit Submitted Form: `pg_coll_image_refusal()`, asked by `pg_coll_check_field()`. Before, `image.jpg` holding a HEIC passed and stood broken in the gallery, and `IMG_1.HEIC` was refused without saying what to do.
- `pg_panel_upload_files()` (product and product group pictures) through `pg_image_heic_split()`: the rest of the batch is stored. `product_builder.js` lets .heic through `UPLOAD_TYPES`, so the server's sentence stands on the tile instead of "is not a picture". On a phone the tile cuts it after two lines, so the line under the tiles says the first reason whole (`failWhy()`); a failed row with `final` gets no Try again.
- `editor_add_file.php` when the address carries `picture=1`, which only the Image dialog's address does (`_pg_wysiwyg_file_properties()`).
- A product form's File Upload field with Images on (`pg_pfu_file_refusal()`, #20203), unless its other file types name heic or heif; a field with no type chosen takes it as a file.
- The proof of an order line (`pg_order_proof_panel_heic_refusal()`, #22447), by the name too, though it takes any other file: the buyer's page draws it (`commerce/order-line-proofs-hunt.md`).
- The Artifact Canvas: Import, a drop, a paste and the Image tool (`importSays()`, by the type or the name, in the browser; Safari opens the photo).
- `pg_picker_upload_answer()` for a kind whose types are all pictures; `pg_launch_summary_files_add_held()` for a customer's answer.

Pinned by `tests/image_heic_refusal_test.php`.

Related: docs/memory/platform/editor-image-upload-refusals.md, docs/memory/platform/browser-image-preshrink.md
