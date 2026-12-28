---
name: assistant-column-place-kept
description: The Assistant column keeps its scroll places and caret when a window takes it in or gives it back, and reads once what another window wrote into the same talk (catchUp, leave)
module: assistant_panel
---

## Why did the talk jump to its first line when a window opened? (#21819)
- `place()` (`assets/js/pg_assistant_panel.js`) moves `#assistant_panel` into the dialog and back; a box taken out of the document loses its scroll place.
- Now `remember()` reads the place of every scrolled box of the column before the move and `restore()` sets it after: the talk, a long card, a code block, the field with its caret. A talk that stood at its end is put at its end, however long it has become.
- A column not drawn has no places to read: `shut()` remembers them before it hides the column, `open()` sets them, so a window that came and went meanwhile changes nothing.
- The focus is never set by it. The column comes back while the closing window still makes the page inert; the focus the window then gives back puts a field's caret before the first letter, so the fields are set once more at the dialog's `close` (`caretWaits`).

## Why did the column miss the lines written in the canvas? (#21821)
- It polls only while a request it knows of runs, and a line sent from another window of the page was not known to it.
- One door: `pgAssistantPanel.catchUp(assistant)`. The column reads once what came after its last line (`refresh()`, `assistant_talk_sync` with `after_id`) and goes on only while that answer says a request runs. No standing poll. Shut, or while the talk is still being read, it does so when it is opened or drawn; another assistant's talk is left alone.
- A window that draws the talk with `pgAssistantTalk.mount()` calls the handle's `leave()` as it closes or picks another assistant: its talk stops reading and the column catches up, once more when a line still on its way was taken.
- A reading that failed or came too late is made again (`written`, `caughtUp`), with the tab's next look at the latest. No job is started by it; the cards work as after a reload.

## Who writes into the talk beside the column?
- A line of a talk is written only behind `ws_talk_open()`; its callers were read (2026-12-26).
- The Artifact Canvas's Assistant tab: `leave()`. An assistant's answer in a Workspace note, whose cards and drawings stand in the asker's talk: `workspace.js` calls `catchUp()` as the note takes the answer.
- The dashboard's card reads the talk again itself (`pgAssistantPanel.open(from, true, key)`).
- The Page Design Studio has no column on its page. A task's cards stand on the task. The list screens' boxes and the charts write into no talk.
- A new one calls `leave()` or `catchUp()`; nothing else is needed.

## Does a reading move the talk?
- No: `draw("stay")` leaves the talk where the person scrolled it, with the scrolled boxes inside its lines, and at its end when it stood there. Before, each reading of a running request (every 3 s) took it to the end. Sending a line still goes to the end.

## What else was met?
- A canvas the browser closed by itself is shown again; its talk had stopped reading for good. It stops only once the canvas is finished.

Tests: `tests/assistant_column_place_test.php`, on `tests/helpers/small_dom.js`, a small document under Node for scripts that move and scroll nodes.

Related: docs/memory/ui/assistant-panel-over-window.md, docs/memory/ui/assistant-panel-talk.md
