---
name: contact-photo-tile
description: The contact photo on Add Contact and Edit Contact as one picture tile with its menu (PT7): states, what it posts, Remove with Undo, pg_contact_photo.js
---

## How is the contact photo drawn?
- One picture tile of the picture tiles recipe in the status column (`section.pg-pics.pg-pics-single`, `#pg_contact_photo`): no grid, no cover, no grip; the menu's dots and Remove at its top right. Without a photo a dashed tile (`.pg-pics-one-add`, "Choose from Files") opens the picker; on Edit Contact it holds the contact's letters, on Add Contact the plus. "Change Image" and the double click are gone.

## Where do its states come from?
- `pg_contact_form_photo($values)` reads the files row of `file_id` and the edit right (File Manager rule: folder edit rights, Designer for a design file); `pg_contact_form_photo_facts()` (pure) gives `file`, `address` (`contacts.image`, file id 0), `gone` (row deleted: letters, the id posted again) or `none`; `pg_contact_form_photo_tile()` (pure) draws it.

## What does it post, and what do Remove and Replace do?
- It posts what the save reads, as before (`contact-form-checks.md`): `file_id`, plus `image_url` beside `file_id` 0 for an address. Remove detaches the tile with its inputs (saved without a photo), Undo on the line under it until the next action. Add Contact now keeps a pick after a refused save (`$values`).

## What drives it?
- `assets/js/pg_contact_photo.js` (no bundle) drives it with `pg_pics_menu.js`: View, Edit in Artifact Canvas, Optimize, the two turns, Replace…, Show in File Manager, Remove; no Make cover, no moves and no Scale down (the ceiling is a product photo's). A pick is drawn by `software_image_picker()` with `SingleImage` through `pgPicsTile()`, its grip dropped. Tests: `tests/contact_photo_tile_test.php`.

Related: docs/memory/ui/contact-shared-form.md, docs/memory/ui/picture-tiles-menu.md, docs/memory/ui/picture-tiles-file-actions.md
