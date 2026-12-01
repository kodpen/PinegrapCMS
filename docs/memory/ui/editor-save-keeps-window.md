---
name: editor-save-keeps-window
description: Save in the Word, Excel and image editors (File Manager's file window, a channel's Preview, the Artifact Canvas) only saves: the window stays open, the unsaved mark clears, a notice says it was saved (#12607)
---

## What does Save do in the office and image editors?
- Owner (2026-12-01, agent channel, poll 2, message 69): "Kaydet açık bıraksın". Save only saves: the window stays open, the unsaved mark clears and a short notice says it was saved.
- Closing is the window's own close button, which still asks while there are unsaved changes. The file list behind is refreshed when the window closes, or at the save when that costs nothing.
- All three editors behave the same: a Word file, an Excel file and an image.

## What did it fix?
- #12607: Save wrote the file and closed the window; going on with the work meant finding the file and opening it again.
