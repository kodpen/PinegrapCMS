---
name: assistant-design-card-newest
description: Why a design's card in an assistant's talk shows the version a later sentence, an undo or a save made, wherever the card stands; the requests it takes
---

## Why does the first answer's card show a later edit?
- The answer that edits a design of the talk names it in its request's work file as `redrawn` (`ws_talk_design_redrawn()`), and its line carries that design's card as it is now. `designsNow()` in `pg_assistant_talk.js` puts it on every drawn line that holds the same file, so the card stands where it stood and no request is added.
- Before (#22208) an edit named nothing and the first answer was not read again: its card kept `?v=2` until the page was loaded anew.

## What of a save or a restore made in the Artifact Canvas?
- `refresh()` of the talk reads the answers that hold a design again whenever it asks at all (`again`, 20 at most, those with something open first): the talk told by another window, a tab entered again after a decision, an answer that came in. With nothing open and nothing behind it asks nothing, as before.
