---
name: workspace-editor-mark-state
description: How a Workspace writing box reads whether a selection carries a mark (#14667): only the selected part of each text node; an emptied box keeps no mark waiting
---

## When is a selection read as marked?
- When every word it selects carries the mark: `marksAt()` (`assets/js/workspace_editor.js`) reads, for each text node of `textsIn()`, only the part the range covers (`pickedText()`, by its offsets), and a part of spaces alone does not count. Since PR #14680 (#14667).
- Before, whole text nodes were read before `splitEdges()` cut the selection's ends: a double-click takes the word and the space after it, that space starts the next unmarked node, the answer was "not all marked" and Highlight wrapped the space in a second `<mark>` instead of taking the first off.
- The same reading serves Bold, Italic, Strike-through and Highlight (`applyMark()` asks `marksAt()` before it cuts the edges) and the buttons' pressed state.

## Does an emptied box keep a mark waiting?
- No (PR #14680, #14666): `Editor.tidy()`, run on every input, forgets the marks waiting at the caret (`surface.wsMarks`, `forgetWaiting()`) once the box is empty, and puts the caret back in place, which drops the browser's own typing style of the deleted words (a highlight's background). Not while a word is being composed (`wsComposing`).

## How is it tested?
- `tests/workspace_editor_mark_state_test.php` runs `marksAt()` under Node on a stand-in for the nodes and a range: a marked word with the space after it reads as marked for each of the four marks; a word or letter of the unmarked text in the selection reads as not marked. The emptied box was not run in a browser.
