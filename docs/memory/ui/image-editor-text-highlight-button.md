---
name: image-editor-text-highlight-button
description: The Artifact Canvas Text panel's Highlight part: the kinds and colour for the next mark, the button's two acts (Highlight, Remove highlight), the caret after a press, the keyboard's way to it
module: image_editor
---

## What does the panel show?
- The Text panel's Highlight part, after Effects and before Details, not on a curved text: an icon row Highlighter, Brush, Underline, then the colour control with the Highlight button.
- While typing, Highlight marks the selection, else the word at the caret; where that meets a mark the button is drawn pressed, reads "Remove highlight" and clears every mark met (`M.textMarkAt()` answers the range and `marked`, `M.marksToggle()` acts). At a caret by a bare word the mark it is in or at the end of counts, so a mark made with the space after a word can be taken away at once.
- `showMarkAct()` follows `selectionchange`, typing and every panel redraw (undo, redo). Not typing, the button is off with the tooltip "Select words to highlight".
- A press that marks puts the caret at the mark's end with nothing selected: the selection's colour covered the mark, nothing was seen, and a second press removed it (#20237). A press that removes keeps the selection.
- Tab in the typing box goes to the panel's first control and Shift+Tab there back (`textTabStop()`), the typing kept on; before, Tab ended it and the button was out of the keyboard's reach.
- A kind or colour chosen is kept for the next mark only (`editor.markStyle`): a mark is restyled by clearing it and marking again. Labels: `pg_image_editor_strings_text_marks()`, merged into `pg_image_editor_strings_text()`.

Related: docs/memory/ui/image-editor-text-highlight.md, docs/memory/ui/image-editor-text.md
