---
name: design-delete-template-parts
description: What a deleted design takes to the Recycle Bin besides its pages (TF7): its template's components and folders left empty, how they are told apart, how a restore brings them back
module: design_leftovers
---

## What goes with a deleted design?
- Owner (2026-12-04, `workflow/decisions-made-product-157.md`): the template's folders left empty, its components and its menu items go to the Recycle Bin with the design and come back when it is restored; a part another design or page uses stays.
- Only a design made from a template (`style.style_template` set) takes more than its pages. Only while the bin holds styles (`pg_recycle_style_ready()`); before that upgrade a delete is as it was.

## How are a template's parts told from the operator's own?
- From what Publish wrote, no new column: a shared component's `category = 'template:<template>/<key>'`, a system widget's `template_origin` in `system_region_config` (`design-templates-rows.md`).
- Folders: by the names the template file gives them (`_pg_tpl_folders()`): a top-level one by its name or its `-2` … `-99` form, holding a page of the design somewhere inside; a nested one by its name under its parent.
- Menu items: a template writes no `menu_items` row. Its menus are links inside its header and footer components and go with them.

## Which parts stay?
- A component placed on a page that is not the design's (the bin included) or inside a component that stays; one placed by another design from the same template.
- A component a pop-up shows (Auto Dialogs, `auto_dialogs.component_id`), and what it places: without the row the site leaves the pop-up out.
- A folder holding a file, a page of another design or a folder the template did not make; its parent stays with it.
- The pure rules: `pg_design_leftover_components()`, `pg_design_leftover_folders()` (`tests/design_leftovers_test.php`).

## Where do they wait, and how do they come back?
- Components have no bin item type: their rows and grants go into the design's restore record (`recycle_bin.item_data`, keys `components`, `component_grants`) and are deleted; the bin's design row says "N page(s), M component(s)".
- Folders: the topmost one goes under the bin with its subfolders, one `folder` bin row each, as the File Manager's delete does; the record keeps them as `template_folders`.
- A restore of the design writes the components back under their ids, or new ones with the pages' `sharedId` and `<!--pg-shared-ref:ID-->` rewritten (`pg_design_leftovers_restore()`); a taken name gets " [n]". The File Manager puts the folders back before the pages (`pg_recycle_style_folders()`).
- A page restored alone brings its design and the components back; the folders stay in the bin and the page goes to the root.
- The restore reads the folder map once a request; a folder put back earlier in the same restore now counts as out of the bin, so its pages go into it, not to the root (found by TF7: every Salon page landed in the root).

## What do the confirmations say?
- Designs home Delete and the editor's Delete: "The N component(s) and M folder(s) its template made will go with it; whatever another design or page uses stays." The answer after: "… went with it."
