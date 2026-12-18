---
name: block-windows-calc
description: The Calculation window on the block windows' frame (BW2): its head (title as the name, line count, Undo and Redo of the writing area), the one-line tool row, the hint as a status line at the foot
---

## What does the Calculation window's head show?
- Tile `bi-calculator`, `pg-tone-violet`; the block's title as the name, renamed in place (`rename`, at most 160 characters), "Untitled calculation" while it has none; the count of written lines as meta ("{var:1} lines" / "{var:1} line", blank lines not counted); the state; Undo and Redo; the main button from `windowMain()`; Close.
- The "Title" field above the body is gone from this window: `titled()` keeps the title with `set()` / `value()` and puts it back above the block as before (`::: Title`).
- A title can be emptied in the head (`placeholder`, since BW4 #16355): the block is stored without its `::: ` line and the name shows "Untitled calculation". A name renamed to that word itself is stored as no title too.

## How do Undo and Redo work there?
- They walk the writing area's own history, the one Ctrl+Z walks: `document.execCommand('undo' | 'redo')` on the focused area.
- The browser keeps the steps and does not tell how many: the window counts `input` events (`historyUndo` / `historyRedo` move one step back or ahead) for the buttons' dim ends, and a walk that changes nothing marks that end. Typing a word may be one browser step and several counted inputs, so a button can stay lit one press longer.
- Decimals and Unit are not in that history.

## What does the body look like?
- `dialog.ws-calc-window` (added only with the head): the body is a column without padding; the tool row, settings, area, names and preview keep the dialog's side space.
- Tool row, one line, wrapping only under 640 px: "Template", "Functions", the operation buttons, then "Group", "Hide", "Blank line", "Remark" as `pg-icon-button pg-icon-button-sm` (`aria-label` the name; the tooltip the name with the old help on its second line).
- "Decimals" and "Unit" stay on their own row under it, as board 5 draws them (the plan's words put them in the tool row; the drawing wins).
- The three-line hint is `div.office-note.office-status.ws-calc-hint` at the foot, held at the bottom while the body scrolls (sticky), at most 8em high and scrolling inside.

## Where does the focus go when it opens?
- On the writing area (`autofocus`): the head's name is a button now, the dialog's first control, and a key typed before the `shown` event started a rename (found on the sandbox: "A = 2" typed at once became the name).

## What did the step fix beside it?
- Checklist: the item being written lost its 2px focus ring inside the row's grey ground (`.ws-check-edit-row > .ws-cell-edit:focus-visible`), a box in a box BW1 left.
- Checklist and Code block: the "Title" field's help is cut with an ellipsis at 390 px, whole in the field's tooltip.

Related: docs/memory/workspace/block-windows-frame.md, docs/memory/workspace/workspace-block-windows.md, PR #16252
