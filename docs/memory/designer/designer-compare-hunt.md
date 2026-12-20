---
name: designer-compare-hunt
description: Bug hunt of the designer's Compare window (#17094): what was fixed, what read clean, what was left
---

## What was fixed?
- Inline markup in a text read as a space: a space taken out before new bold words was a look change, and Before/Now showed "Hel lo" for `<b>Hel</b>lo`. Block tags and `<br>` part words now (`designer-compare-reader-skips.md`).
- A tree handed as a list of top nodes: a reorder of them read "Nothing has changed"; they are siblings now (`designer-compare-changes.md`).
- A revision that could not be read (deleted, refused) read as a page never published, with an empty frame; now unreadable, its picture "could not be drawn" (`designer-compare-look-tab.md`).
- Slider / Side by side and Desktop / Phone kept the scroll's pixel offset at the new scale, so the chosen row's element left the view (`PgCompareLook.keepScroll()`).

## What read clean?
- `compare_render` (`includes/panel/designer.php`): token checked (`validate_token()`), the page must exist and be the user's to edit (`pg_designer_revision_page_ok()`), the tree goes through the save's gate (`pg_designer_gate_tree()`), the session is lent empty, nothing written; a new version's live side is checked by its own id.
- The reader's moves (into another parent, to the top, a node moved and edited gives both rows, a move into an added container), entities, editor-only props, ids doubled by order, the rows' grouping.
- A second open replaces the first (`open()` closes it; answers for a closed window are dropped by `seq`); focus back to the opener; Escape and Tab inside the window; the given side's foot and action.
- The Code tab: Myers line diff with a 4,000-edit cap (falls back to all removed / all added), long lines wrap (`designer-compare-code-tab.md`).

## What was left?
- An element without an `_id` is matched by place (`#0.2`): an element added above an id-less box shifts its key, so the box reads removed and added. Documented matching, not changed.
- A picture drawn by the editor itself (no `compare_render` answer) carries no `data-pg-node`: a chosen row outlines nothing there.
