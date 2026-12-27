---
name: assistant-design-card-newest
description: Why a design's card in an assistant's talk shows the version a later sentence, an undo or a save made, wherever the card stands; the requests it takes
---

## Why does the first answer's card show a later edit?
- The answer that edits a design of the talk names it in its request's work file as `redrawn` (`ws_ai_task_made_kept(…, 'redrawn')`, read by `ws_talk_designs_named()`), and its line carries that design's card as it is now. `designsNow()` in `pg_assistant_talk.js` puts it on every drawn line that holds the same file, so the card stands where it stood and no request is added.
- Before (#22208) an edit named nothing and the first answer was not read again: its card kept `?v=2` until the page was loaded anew.

## What of a save or a restore made in the Artifact Canvas?
- Whenever `refresh()` of the talk asks at all, `drawnOn()` adds the last answer that spoke of each design to `again` (20 at most with the open ones). With nothing open and nothing behind it asks nothing, as before.
- The canvas tells the page's Assistant column when it closes: by its own talk's `leave()`, or, with its Assistant tab never opened, by `pgAssistantPanel.catchUp('')` when the file was saved or a version restored. One reading.

## What of a channel?
- It never had the fault: an edit redraws the canvas's own message, and "Undo" (`ws_canvas_undo()`, only on a person's canvas an agent edited) answers with the message anew. "Compare" stands on proposals' cards, never on a design's.

## How many requests does a sentence take?
- As before the change: one send, two kicks, two readings, two of the picture's drawing by the tab, two readings with `again`; an idle talk sends none (measured on a talk of 34 lines).
