---
name: product-group-opened-earlier
description: Edit Product Group and the groups and pictures of Edit Product saved from a tab opened earlier keep what was changed meanwhile; a group moved in both places is asked about (#19495)
---

## What was the symptom?
- Edit Product Group posts every value it was opened with. A group moved under another group in the Catalog Manager went back under its old parent when a tab opened before the move saved a new short description, and nothing said so (#19495).
- Enabled, the pictures, the texts and the places of the products and child groups went back the same way. Edit Product did it with Parent Product Groups and the pictures.

## What does an Edit Product Group save do now?
- The form carries what each field had when it opened (`<field>_was`). A field nobody changed on the screen is written as it is stored now; one changed on the screen is written as posted.
- Parent Product Group changed on the screen and moved elsewhere meanwhile: the save is refused once, names the group's place now, and comes back with everything typed. A second Save moves it to the chosen parent.

## And Edit Product?
- Only what was ticked or unticked on the screen is added to or taken out of the product's groups as they are stored now. Pictures nobody touched stay as stored.

## Which neighbours already did this?
- Edit Page's folder (`ui/edit-page-opened-earlier.md`) and the File Manager's file window, which replaced Edit File (`ui/explorer-file-window-stale-save.md`).

Related: docs/memory/ui/product-group-shared-form.md, docs/memory/commerce/product-price-edit-was.md, docs/memory/commerce/product-stock-edit-was.md
