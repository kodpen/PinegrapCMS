---
name: assistant-column-behind-question
description: Below 1200 px the Assistant column waits behind a question window (pgConfirm, ws-ask): the data-pg-question sign, which windows carry it, what stays in place, focus and Escape (#22216)
module: assistant_panel
---

## Why was a delete button under the Assistant column? (#22216)
- Between 768 and 1199 px the open column moved into every modal window and lay over its right edge; a question 500 px wide lost its text and its action button.
- Now a window marked `data-pg-question` never takes the column in below 1200 px, wherever the question was opened.

Related: docs/memory/ui/assistant-panel-over-window.md
