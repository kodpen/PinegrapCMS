---
name: design-delete-template-parts
description: What a deleted design takes to the Recycle Bin besides its pages (TF7): its template's components and widgets, the template's folders left empty; how they are told from the operator's own; how a restore brings them back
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
- A folder holding a file, a page of another design or a folder the template did not make; its parent stays with it.
- The pure rules: `pg_design_leftover_components()`, `pg_design_leftover_folders()` (`tests/design_leftovers_test.php`).
