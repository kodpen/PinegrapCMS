---
name: assistant-column-place-kept
description: The Assistant column keeps its scroll places when a window takes it in or gives it back, and reads once what another window wrote into the same talk (catchUp)
module: assistant_panel
---

## Why did the talk jump to its first line when a window opened?
- `place()` (`assets/js/pg_assistant_panel.js`) moves `#assistant_panel` into the dialog and back; a box taken out of the document loses its scroll place (#21819).

## Why did the column miss the lines written in the canvas?
- The column polls only while a request it knows of runs; a line sent from another window of the page is not known to it (#21821).

Related: docs/memory/ui/assistant-panel-over-window.md, docs/memory/ui/assistant-panel-talk.md
