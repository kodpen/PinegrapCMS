---
name: designer-opens-row
description: The "Opens on click" row of a button's and a link's Options: the page's modals and offcanvases, the pair it writes, a hand-wired button, a missing target (#15350)
---

## What does the row do?
- Options of a link (Link Options, and the Link rows of the button panel) and of a `<button>` show "Opens on click": "Nothing" plus every modal and offcanvas of the page and of the shared components loaded with it, by their Layers name (the id added when two share a name; an unnamed one reads "Modal" / "Offcanvas").
- Choosing one writes `data-bs-toggle="modal|offcanvas"` and `data-bs-target="#<id>"` to the element's `_attrs`; "Nothing" removes the pair and leaves other attributes. A collapse or dropdown toggle is not a dialog opener: the row shows "Nothing" and "Nothing" leaves it alone.
- Only a dialog with an element id is listed; a shared component reference is not walked, its loaded tree is.

## What does a button wired by hand show?
- Its dialog, read from `data-bs-target`, or from a link's `href="#id"` when the toggle has no target.
- A target no longer on the page is not shown as "Nothing": the row reads "Missing: #<id>" with a note under it; picking it again changes nothing, "Nothing" or another dialog rewrites it.

## Where is the code?
- Pure helpers before the IDS block of `assets/js/style_designer.src.js`: `_sdDialogTargets(roots)`, `_sdOpensState(node, targets)`, `_sdSetOpens(node, id, kind)`. The row: `_sdOpensRow(n)` beside `propsLinkOptions()`; the change handler on `select[data-opens]` beside the `data-btn-attr` handler.
- Tests: `tests/designer_opens_row_test.php` (Node, via the runner of `designer_collapse_state_test.php`).

## Why "Opens on click", not "Opens"?
- The Turkish pack already has "Opens" as "Açılış" (an opening time, queue places and programs); the row takes its own key, "Opens on click" / "Tıklayınca açar".

## What was decided?
- Architect (2026-12-13): a button's and a link's Options get an "Opens" row listing "Nothing" plus the page's modals and offcanvases by name; a choice writes data-bs-toggle and data-bs-target to the dialog's id, "Nothing" removes them; a hand-wired button shows its target; a deleted target shows as missing, not "Nothing"; the row copies an existing select row (no drawing). Issue #15350 part (b); part (a), the palette Modal and Offcanvas bringing their opener button, is a PR of its own.

Related: docs/memory/designer/designer-interactive-blocks-hunt.md, docs/memory/designer/designer-options-new-row.md
