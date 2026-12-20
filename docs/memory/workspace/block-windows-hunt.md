---
name: block-windows-hunt
description: Bug hunt of the writing box's block windows (frame, Checklist, Code block, Calculation, table window, Write a note): what was fixed, what read clean, what was left
---

## What did the hunt look at?
- The block windows of `assets/js/workspace_editor.js` (`modal()`, `windowMain()`, `openTable()`, `openChecklist()`, `openCode()`, `openCalc()`), the channel's "Write a note" (`write()` in `workspace_channel_notes.js`) and the channel's "Add a table" window.
