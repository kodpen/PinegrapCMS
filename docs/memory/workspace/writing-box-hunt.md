---
name: writing-box-hunt
description: Bug hunt of the Workspace writing box (PGWsEditor, workspace_editor.js) and its server twins in render.php (PR #17093): what was fixed, what read clean, what was left
---

## What was fixed (PR #17093)?
- A bold, strike or italic whose own sign is in its words (bold `5*3`, italic `snake_case`) was written `**5*3**` and shown with its signs after Send. `markWords()` writes such words without the mark, as a highlight holding `=` already was.
- An italic inside a word (`un` + italic `believ` + `able`) was written `un_believ_able`, which the server shows as underscores. `italicFits()` writes it without the mark when a letter, figure or `_` touches either sign.
- A mark or link around a person or record tag (`**hi <@user:5> there**`) showed its signs: `ws_render_inline()` draws a tag apart from the words around it. `wrapLines()` now wraps each run between tags on its own.
- A mark, code or link's words over 300 characters once escaped (the server's limit) showed their signs; they are written without them (`escapedLength()`). Code inside a link's words broke the link on the server: its backticks are left out.
- A link whose address holds `(` or `)` (Wikipedia) was stored as `[words](…_(planet))` and shown with `[words](` on screen. `urlParens()` writes them `%28`/`%29` in the link tip, a pasted link and a URL pasted over words.
- Ctrl+Shift+B, I, E and K were taken as bold, italic, code and link, stealing the browser's bookmarks bar, developer tools and console. `markKey()` takes them only without Shift.
- A text dropped into the box went in at the old selection, over the selected words, not where it was dropped; a drag of the box's own words replaced them with their plain text (marks and tags lost). `dropCaret()` puts the caret at the drop point; a drag from the box itself changes nothing.
- Tests: `tests/workspace_editor_written_test.php`; the drop was run in headless Chromium on the editor alone.

## What read clean?
- Smart paste's safety (`pasteWalk()`, `PASTE_DROP`, `PASTE_LINK`: scripts, event attributes, `javascript:` and `data:` links never survive); undo around paste, link over words and autoformat (`change()`); `pastedFiles()` and the paste of files; `findReplace()` keeping marks; `listMarkup()` and `listLine()` against `ws_list_line()`; `autoMark()` against the server's highlight.

## What was left?
- A bullet item whose words start with `[ ] ` is stored `- [ ] …` and drawn as a checklist item; a numbered list of one item is drawn as text. Markdown's own reading; not changed.
- Moving words by dragging them inside the box does nothing now (before, it lost their marks); a real move would need the box's markup of the selection put in at the drop point.
