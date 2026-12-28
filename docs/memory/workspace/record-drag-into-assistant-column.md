---
name: record-drag-into-assistant-column
description: The panel's Assistant column as a drop place for a dragged Workspace record and the target of "Ask the assistant" on panel screens (PP16b)
module: assistant_panel
---

## What does the column take?
- A record dragged with a mouse onto its writing box (`#assistant_panel #pg_assistant_field`'s form): the tag's text at the caret, a space on each side (`workspace_ref_drag.js`, `PGWsRefDrag.intoTalk()`); the line carries the tag as any tagged line does.
- While such a drag is over the page the box shows the drop state "Drop to talk about it" (`record-drag-into-talk.md`), in `--pg-accent` with the box's corners (`#assistant_panel .ws-ref-drop` in backend.src.css): the column stands outside the workspace's `--ws-accent` scope.

## What does "Ask the assistant" do?
- `refAskItem()` (`workspace.js`), on the Workspace and on every panel screen where `window.pgAssistantPanel` is there: it closes the open drawers (`dialog.drawer[open]`, `pgUI.drawer.hide()`; a Bootstrap 6 drawer keeps the page inert till closed), then `pgAssistantPanel.ask(ref)`.
- `ask(ref, from)` in `pg_assistant_panel.js` opens the column and puts the tag in its field at once when the talk is drawn, else once it is; a failed reading drops it.
- No column: the entry is left out.

- The caret is where it was left, though the field lost the focus to the drag; selected words stay and the tag follows them. Before #22626 the tag always went to the end.
- It is typed in (`document.execCommand('insertText')`), so Ctrl+Z takes back the tag and nothing else; without that command the value is written and an `input` event sent.
- Over the field's length limit nothing goes in and `pgToast()` says "The record does not fit in the line. Shorten it and try again." (`as_full`, #22626; before it nothing was said). On a phone, where the column covers the screen, a notice stands over it (`ui/panel-toast-timing.md`).

## What does a file from the computer do there?
- Let go over the talk's box (`.pg-assistant-box`, the column's and the Workspace talk's) it waits above the field as one chosen with "+", the first of several; a file over the limit is refused in the box. `dropsFiles()` and `takeFile()` in `pg_assistant_talk.js`.
- It listens on the window, after the File Manager's document listeners, which give such a drag the no-drop sign outside its list. A picture dragged off a page names a file too, beside `text/html`: that one is left to the browser.
- Before #22626 the browser opened the file in a new tab.

## Where can a record reach the column today?
- On the Workspace itself, from every row of it (#21209); on a record screen after its Workspace drawer opened (`record-drawer-first-opening.md`). The drawer is modal, so from inside it "Ask the assistant" is the road.

## How was it checked?
- `tests/record_drag_hunt_test.php` (the caret, undo, the limit, the file) and Chromium: `record-drag-hunt.md`.
- `tests/workspace_ref_drag_test.php` (the wiring: the column's field, `ask()`, the drawer closed first).
