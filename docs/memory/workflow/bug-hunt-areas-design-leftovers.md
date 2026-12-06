---
name: bug-hunt-areas-design-leftovers
description: Bug hunt of what a deleted design takes to the Recycle Bin besides its pages (2026-12-06): a pop-up's component, the designs home reading every tree per design; what read clean
module: design_leftovers
---

## Which area was it?
- What a deleted design takes besides its pages: the template's shared components and system widgets, the folders it leaves empty, and the restore (`includes/fn/design_leftovers.php` only). Rules: `designer/design-delete-template-parts.md`.

## What was fixed?
- A pop-up (Auto Dialogs, content "Shared Component") showing a template's component lost it when the design was deleted, and the site left the pop-up out without a word. A component a pop-up shows, and what it places, now stays (`auto_dialogs.component_id`, the `$shown` argument of `pg_design_leftover_components()`).
- The designs home asks for every design at once (`pg_design_leftovers_plan()`): each page tree was parsed again for every design made from a template, and each component row again on every pass. Each page tree and row is now read once; the pure function takes the id sets.

## What was read and found clean?
- The markers (`category`, `template_origin`; a template id that starts another's), nesting and cycles of components, a row that stays holding others, another design of the same template.
- Folder matching (the `-2` … `-99` names Publish gives, nested folders, drafts counted in their return folder), the bin move (levels, parked name, one record per topmost folder), the restore under new ids (chained ids, grants, " [n]" names).

## What is left?
- Two designs of one template sharing a header: the header goes with the second one deleted; restoring only the first leaves its pages without it. Rare, not changed.
- A design kept in `style.style_tree_json` only (before the multi-page upgrade) is not remapped on a restore under new ids; a template design always has page trees.
