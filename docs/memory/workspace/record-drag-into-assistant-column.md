---
name: record-drag-into-assistant-column
description: The panel's Assistant column as a drop place for a dragged Workspace record and the target of "Ask the assistant" on panel screens (PP16b)
module: assistant_panel
---

## What does the column take?
- A record dragged with a mouse onto its writing box (`#assistant_panel #pg_assistant_field`'s form): the tag's text at the caret, as in the Workspace talk (`workspace_ref_drag.js`, `PGWsRefDrag.intoTalk()`); the line carries the tag as any tagged line does.
- While such a drag is over the page the box shows the drop state "Drop to talk about it" (`record-drag-into-talk.md`), in `--pg-accent` with the box's corners (`#assistant_panel .ws-ref-drop` in backend.src.css): the column stands outside the workspace's `--ws-accent` scope.

## What does "Ask the assistant" do on a panel screen?
- `refAskItem()` (`workspace.js`) where no Workspace screen is drawn (`app.center` empty) and `window.pgAssistantPanel` is there: it closes the open drawers (`dialog.drawer[open]`, `pgUI.drawer.hide()`; a Bootstrap 6 drawer keeps the page inert till closed), then `pgAssistantPanel.ask(ref)`.
- `ask(ref, from)` in `pg_assistant_panel.js` opens the column and puts the tag in its field at once when the talk is drawn, else once it is; a failed reading drops it.
- No column and no Workspace talk: the entry is left out.

## Why does the column's drop live in the Workspace bundle?
- `tests/js_bundles_test.php` allows a source in one bundle only, and only Workspace rows carry a tag yet, so the drop place is in `workspace_ref_drag.js` and `pg_assistant_panel.js` calls `window.PGWsRefDrag` only when it is there.
- PP17's panel rows need the module on screens without the Workspace bundle: it then moves to a bundle of its own loaded by both.

## Where can a record reach the column today?
- Where the Workspace bundle and the column share a page: a record screen after its Workspace drawer opened (`record-drawer-first-opening.md`). The drawer is modal, so from inside it "Ask the assistant" is the road; workspace.php has no column.

## How was it checked?
- `tests/workspace_ref_drag_test.php` (the wiring: the column's field, `ask()`, the drawer closed first).
