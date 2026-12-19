---
name: workspace-code-fences
description: How a block of code opens and closes in Workspace texts (render.php, workspace_editor.js): CommonMark fences, backticks or tildes, three or more, words after the language
---

## Which line opens a block of code?
- Read as CommonMark reads a fence (`ws_code_fence_parts()`, `includes/workspace/render.php`): three or more backticks or tildes at the line's start, then an info string. Its first word is the language (`ws_code_fence_open()`, '' for none, cut to 40 characters); the words after it are `ws_code_fence_info()` (a hesap block's settings).
- ```` ```python title=x ````, ```` ```js ````, ```` ``` ````, `~~~`, ```` ````md ```` all open a block. A backtick fence whose info string holds a backtick opens nothing, so a line that only starts with inline code (```` ```npm ci``` first ````) stays text.
- Indentation before the fence is not limited (unlike CommonMark's three spaces), as before.

## Which line closes it?
- `ws_code_fence_close($line, $open)`: the opening fence's own sign alone on the line, at least as long. ```` ``` ```` never closes `~~~`; ```` ```` ```` closes ```` ````md ```` but ```` ``` ```` inside it is code. A block never closed runs to the end.
- Every caller passes the opening line: the renderer, `ws_code_fence_lines()` (the "As read" tab's `ws_markdown_headings()`, refs, timeline, guests), calc, blocks, note .docx, table import, share links text, checklists (`ws_checklist_items()`, task work, recurrence, templates).

## Does the writing box read the same?
- Yes: `fenceParts()` / `fenceOpen()` / `fenceInfo()` / `fenceClose(line, open)` in `assets/js/workspace_editor.js` are its twins. `parseBlocks()` keeps the opening and closing lines as written, so `~~~`, ```` ```` ```` and the words after a language come back unchanged; an unclosed block gets its own fence.
- Where a person's text must not start a block (a moved chat's line, a guest's text, a prototype comment's task words), `~~~` is broken or taken like ```` ``` ````.

## Why?
- Architect (2026-12-19, agent channel note 39): the renderer follows CommonMark like every other reader. Before, ```` ```python title=x ```` was no code in the conversation or on the "As read" tab (only a hesap block took words after its language): a `# comment` inside became a bold heading and the closing fence opened a block that ran to the end. `~~~` and longer fences were no code either.
- Tests: `tests/workspace_render_test.php` (`code_fences`), `workspace_calc_test.php`, `workspace_templates_test.php`, `workspace_editor_headings_test.php` (`fences`).
