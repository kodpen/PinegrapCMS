---
name: designer-inline-text-save-key
description: Ctrl+S / Cmd+S while a text is being written on the designer canvas: saves the typed words, keeps the text open; what Escape and undo do after it
---

## What does Ctrl+S do while a text is being written?
- It saves the open page with the words typed so far; the text stays open, the caret stays. Both key handlers (`_ieKeydown`, `_vtKeydown`) let this one key (`_sdIsSaveKey()`) go on to `_sdShortcutKeydown()`; every other key stays stopped. They stopped it too, so nothing was saved and the browser's own save dialog was free to open.
- Before the save the words are taken into the tree: the label span writes its text only at blur (`_vtTake()`), and `takeForSave()` makes the typed text the one the edit started from, with a new undo snapshot.
- Escape after a save goes back to the saved words, not to the older ones; undo then leads through the saved words to the first text. It holds for a refused or failed save too: the words are taken before it.
- Tests: `tests/designer_inline_text_test.php` runs both handlers under Node.
