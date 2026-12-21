---
name: record-drag-into-talk
description: A Workspace record dragged into a channel box or a talk's field puts its tag at the caret; data-pg-ref, the drag type, the drop state, "Ask the assistant" (PP16a #17303)
---

## What does a drag do?
- A row that carries `data-pg-ref` (its tag, `<#kind:id>`), dragged with a mouse into a writing box, puts the tag there: in a channel's or a discussion's box the chip the `#` list puts there (`wsEditor.replaceTyped(0, {token, shown, icon})` at the drop point), in a talk's plain field (the Workspace talk's `#ws_assistant_field`, the panel's Assistant column's `#pg_assistant_field`) the tag's text at the caret with a space on each side. The line then carries the tag as any tagged line does.
- Shown words as the `#` list writes them: "#" before a record's label; a message's chip says "Message #12" (`mr_label`) without one.
- Rows: a message (`ws-msg`, not deleted, not a system line), a task's list row (`taskRows()`, My Tasks' rows through `rowParts.menu`), a Board card of a task (`cardNode()` in `workspace_board_channel.js`, My Tasks' board too), a Planning Board plan item (`<#plan:N>`, a `ws_events` row).
- Not a note or a flow: neither has a tag kind (`ws_tag_type_keys()`); their drag waits for one, added as PP3 adds kinds.

## How is the drag told apart?
- `assets/js/workspace_ref_drag.js` (`window.PGWsRefDrag`, in the workspace bundle before `workspace_replies.js`): `mark(node, kind, id, label, icon)` sets `data-pg-ref`, `-label`, `-icon`; a document `dragstart` adds the type `application/x-pg-ref` (JSON `{token, label, icon}`) beside what the row's own drag sets. A drop elsewhere does nothing new: no `text/plain` is added.
- A Board card keeps its own drag (`effectAllowed = 'move'`, `self.drag`): the board's columns still take it; a writing box asks the effect the drag allows (`dropEffect()`: move for the card, else copy).
- No drag on a touch screen: `draggable` only under `(hover: hover) and (pointer: fine)`. The `#` list and "Ask the assistant" are the other roads.
- Each press decides (`rowDrags()`, a capturing `mousedown` on a `.ws-ref-drag` row): the row drags only while a box on the page takes a record, and never from a message's words (`.ws-msg-body`), which a press selects; its face, name and time drag it. A Board card keeps its own drag.
- Why: a draggable row's words cannot be selected. From PP16 to the bug hunt of 2026-12-21 no message's text could be selected to copy, and rows dragged with nowhere to drop.

## What does the drop state look like?
- While such a drag is over the page every box that takes it shows the files' drop state (`.ws-drop-overlay` with `.ws-ref-drop`, `bi-hash` and "Drop to talk about it", `as_drop`), over the box itself (`.ws-ref-drop-box` gives it `position: relative`), lit (`.is-over`) while the record is over that box. It goes on drop, `dragend` or leaving the window.

## What does "Ask the assistant" do?
- `refAskItem(kind, id, label, icon, fields)` in `workspace.js`: in the task menu (`taskMenu()`, after "Open the task"), a message's More (`group: 'more'`, rank 85), a plan item's menu.
- Where the Workspace screen is drawn (`app.center`) and `BOOT.assistants` has a row: it opens the Workspace talk in place (`app.showAssistant(key, ref)`) and puts the tag in its field once drawn (`PGWsRefDrag.intoTalk()`).
- On another panel screen the Assistant column does: `record-drag-into-assistant-column.md`.
- Neither (no column, no assistant): the entry is left out.

## How was it checked?
- `tests/workspace_ref_drag_test.php`: `token()`, `parse()`, `textInsert()`, `dropEffect()` under Node, and the wiring (the column's field, `pgAssistantPanel.ask()`, the drawer closed first).
- Sandbox 2026-12-21, 1440 px light and dark: a message dragged onto the channel's box (Playwright `dragAndDrop`) became the chip and the sent line carried it; the drop state over the box; the tag on Board cards, My Tasks rows and a Planning Board item; 390 px with touch: no row draggable. Bug hunt 2026-12-21: "Ask the assistant" opened the talk with the tag.
