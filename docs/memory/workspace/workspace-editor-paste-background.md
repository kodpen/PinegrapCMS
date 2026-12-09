---
name: workspace-editor-paste-background
description: When a pasted background colour is a highlight in a Workspace writing box (#14666): only a run set apart from its ground; a page's own colour pastes as plain words
---

## Is a pasted background colour a highlight?
- Only on a run (an inline element: span, font, b…) whose colour differs from the ground it stands on. Since PR #14680 (#14666); before, any colour but white or transparent was one, so text copied from a dark or tinted page arrived as `==…==` throughout.
- The ground: the colour of the blocks around the run (`PASTE_GROUNDS`: p, div, li, td, table, pre, headings…) and the colour every word of the pasted piece shares (`pasteShared()`): a browser's copy writes a page's computed `background-color` on every span, so that colour is the page's own.
- `<mark>` and Word's `mso-highlight` are highlights always, even over the whole piece.

## Where is it in code?
- `assets/js/workspace_editor.js`: `pasteStyle()` answers `colour` (`''` for the colours in `PASTE_NO_COLOUR`: white, transparent and the like) and `highlight` from mso-highlight only; `pasteMarks()` decides, carrying `ground` and `shared` in the walk's context; `pasteMarkup()` starts the walk with `shared: pasteShared(root)`.

## What does it cost?
- A Google Docs selection that is highlighted from its first word to its last shares one colour and pastes as plain words; part of it highlighted pastes as before.

## How is it tested?
- `tests/workspace_editor_paste_test.php`, `test_workspace_editor_paste_page_background_is_no_highlight`: a dark page's computed span pastes as plain words, a tinted card and a striped row too, a run set apart from a dark ground stays a highlight, Google Docs and Word highlights stay highlights.
