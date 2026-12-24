---
name: assistant-talk-spacing
description: The room between the parts of an assistant talk: one value (--pg-assistant-gap) above every line and above whatever comes first in the assistant's turn, the running work list, a card, "Working…"
---

## Where does the room between two parts of the talk come from?
- From one value, `--pg-assistant-gap` on `.pg-assistant-talk` in `backend.src.css`: 10 px without a pointer, the bar's height plus 8 px with one (`assistant-talk-line-bar-show.md`: the bar stands in that room).
- The log (`.pg-assistant-log`) gives it, not the part: a line, the running work list, "Working…", a failed send and a command's card all stand that far under what is above them. A new part put straight into the log has it without a rule of its own.
- Headings of the log (a day, a place, the mark of a New conversation, "Show earlier") keep their own small margins; so does a quiet line under an answer.
- "Working…" under a work list is the same turn: 10 px.

## What did it fix?
- #19714: the running work list had `margin: 0` and stood glued under the person's message. The parts each brought their own margin, and this one had none.

## Why not a margin on the card?
- The next part put first in the assistant's turn would be glued again, and the answer that takes the running list's place would jump by the difference.

Related: docs/memory/workspace/assistant-talk-line-bar-show.md, docs/memory/ui/look-design-examples-talk.md
