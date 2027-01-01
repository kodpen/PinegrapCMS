---
name: designer-content-roles-dynamic-regions
description: A content save (manager, user) keeps the dynamic regions a page or component has and takes no new one: what counts as the same place, which callers ask, the message, the copy by Duplicate Folder
---

## What is the rule?
- Architect (2026-12-31): a save by a role below designer keeps a dynamic region that is on the page where it stands. It adds none, moves none, and changes neither its name nor its attribute (`regionAttr`). The same for the region node and for the `<dregion>` tag typed into a text. Designers and administrators place them as before (PR #24362).
- A page that has such a tag in a text still saves, its words around the tag changed or not. Taking a region out, alone or with its block, is allowed.

## Where is it asked?
- `pg_designer_merge_restricted_tree($stored, $submitted, $refusal)`, after the merge: `_pg_dm_regions_kept()`. Refused, it gives the STORED tree back and sets `$refusal`, so a caller that forgets the message still writes nothing new. A new caller passes the message on.
- Callers: `pg_designer_gate_tree()` (page save, SEO check, Site keeper's words; a page with no stored tree may hold none), `shared_component` / `content_update`, `pg_content_proposals_apply()` (the change stays waiting).
- `pg_designer_save_page()` asks the gate before its dry run answers, so a save of several pages writes none when one is refused.
- `duplicate_page()` with Find & Replace, for a role below designer: `pg_duplicate_page_restricted_tree()` runs the replaced tree through the same merge against the original's. A code node comes back from the original, a marker or PHP tag in replaced text is defused, and a region added, moved or changed leaves that page out of the copy. The body is drawn from the merged tree. A designer's copy, and any copy without Find & Replace, is byte for byte as before.

## Does a copy made with Find & Replace run what a role below designer typed?
- No. A copy by a manager or user goes through the content save's rules (`pg_duplicate_page_restricted_tree()`): a `<?php` tag or a custom-PHP marker in the replacement is defused, a shared component or code node is restored from the original, and a `<dregion>` leaves the page out of the copy. Tried on a sandbox: a replacement of `<?php echo …` stored defused and did not run; `<dregion>…` refused; a plain word replaced and the original's own regions kept running.

## What is "the same place"?
- The same node (`_id`) under the same parents, on the same side of the blocks beside it that are still there. New blocks around it are free; a block moved past it is refused like the region itself moved.
- In a tree from before ids were stored, the blocks that hold a region are matched in order.

## Which texts count as a tag?
- What the expression of `get_page_content.php` finds, and a tag left open or only closed (`_pg_dm_region_tags()`). The text is read a second time without record placeholders and designer regions, which are drawn before the tags.
- Every string of a node but its note counts, also one the page prints escaped. Typed on the canvas the sign is stored as `&lt;` and is no tag.

## Why refuse instead of leaving it out?
- A silent drop leaves the editor showing a region that is not on the page. The refusal keeps the editor's work open to put right.

## What needs no such check?
- Translations: `pg_tr_sanitize_incoming()` keeps no such tag in an inline text, and a plain one is printed escaped. Find & Replace, History restore and the design API ask for a designer.
- No shipped design template holds a dynamic region (searched 2027-01-01).

## Tests?
- `tests/content_save_regions_test.php`.

Related: docs/memory/designer/designer-content-roles-save-gate.md, docs/memory/designer/dynamic-region-in-designer.md
