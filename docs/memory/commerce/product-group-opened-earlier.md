---
name: product-group-opened-earlier
description: Edit Product Group and the groups and pictures of Edit Product saved from a tab opened earlier keep what was changed meanwhile; a group moved in both places is asked about (#19495)
---

## What was the symptom?
- Edit Product Group posts every value it was opened with. A group moved under another group in the Catalog Manager went back under its old parent when a tab opened before the move saved a new short description, and nothing said so (#19495).
- Enabled, the pictures, the texts and the places of the products and child groups went back the same way. Edit Product did it with Parent Product Groups and the pictures.

## What does an Edit Product Group save do now?
- The form carries one hidden field, `opened_values`: a fingerprint of each field and the place of each row as the screen opened. One field, because `max_input_vars` counts fields.
- `pg_product_group_form_keep_unmoved()` runs before every check of the save. A field nobody changed on the screen takes what `pg_product_group_form_stored()` reads now; one changed on the screen is written as posted, so the last save wins when both changed it.
- A product linked meanwhile stays, one taken out meanwhile is not linked again, a row nobody moved keeps its stored place.
- A form without `opened_values` saves as posted.
- Parent Product Group changed on the screen and moved elsewhere meanwhile: the save is refused once, names the group's place now, and comes back with everything typed. A second Save moves it to the chosen parent. The question comes with any other refusal of the same save.
- Every refused save hands its merged values to the form through `$_REQUEST`, pictures and attributes included.

## Why is the description compared without its layout?
- CKEditor rewrites a text nobody touched: attribute order, `<tbody>`, entities, line breaks, `<p>` round plain text. `pg_product_group_form_rich_text_plain()` takes that out for the comparison only.

## And Edit Product?
- Only what was ticked or unticked on the screen is added to or taken out of the product's groups as they are stored now. Pictures nobody touched stay as stored.
- `pg_pb_keep_unmoved_links()` reads `catalog_group_ids_was` and `selected_images_was`, before the variant set check reads the groups.
- Tests: `tests/product_group_opened_earlier_test.php`.

## Which neighbours already did this?
- Edit Page's folder (`ui/edit-page-opened-earlier.md`) and the File Manager's file window, which replaced Edit File (`ui/explorer-file-window-stale-save.md`).

Related: docs/memory/ui/product-group-shared-form.md, docs/memory/commerce/product-price-edit-was.md, docs/memory/commerce/product-stock-edit-was.md
