---
name: document-head-part
description: The shared document head (assets/js/pg_doc_head.js, pgDocHead.build(), #12284): its options in order, setters, the more menu's groups, the phone shape, its words, styles and example
module: doc_head
---

## What is the document head?
- The code of the head whose rule, order and windows are in `document-head.md`. Every window of that file builds it.
- `assets/js/pg_doc_head.js`, served as written, and inside the canvas's bundle: `window.pgDocHead`. It and `includes/fn/doc_head.php` are under `license-editors.txt` (proprietary header), not MIT. A page prints `pg_doc_head_includes()` (once a page): the words as `window.pgDocHeadWords`, then the script.
- No Bootstrap script: the more menu is the head's own (`.pg-doc-head-menu`, closed by Escape, heard on ⋯ too (#14386), an outside press, a row, or Tab once the focus has left it). A row's key stops at the menu, Tab aside (#12485). Styles: block "Look A: document head" at the end of `backend.src.css`. The canvas repeats it in its own sheet.

## What does pgDocHead.build(options) take?
- Each part is drawn only when given, left to right: `back`, `kind` {icon, tone, label} (the tile), `name` with `rename(name)` (renamable; a rejected promise or `false` puts the old name back), `nameMax` (field limit, #12485), `placeholder`, `meta`, `state` + `stateInfo` {time, ago, reason}, `undo` {onUndo, onRedo, canUndo, canRedo}, `slot` (an element), `faces`, `share`, `download`, `main`, `menu`, `grow` {icon, label}, `close`, `words` (the caller's words over the page's).
- `icon(name)`: an element for a Bootstrap Icons name, or null for the font's glyph.
- `main`: {label, icon, style `fill` or `quiet`, `gate` (45 % and inert until a change), onClick}, or {node} for the canvas's split button as it is.
- It returns {root, setName, setMeta, setState, setUndo, setMain ({dirty, label, disabled}), isDirty, closeMenu, destroy}. Close calls `close.onClick(isDirty)`; the window asks in its confirm dialog.

## What are the name and the state?
- The name is a button when renamable: a click puts a field with the accent ring in its place; Enter or leaving saves, Esc restores. Enter and Esc refocus the name; leaving by a click keeps the focus on what was clicked (#12462). Not inside an input method's composition (#12485). `cleanName()` trims and joins spaces; empty keeps the old name; with `placeholder` (#16355) it stays empty, the placeholder shown. Cut with an ellipsis, whole in the tooltip.
- States `saving`, `saved`, `unsaved`, `failed` with the note's words "Saving…", "Saved", "Unsaved changes", "Could not save"; `failed` shows the reason as tooltip, `saved` the time; with `ago` it adds "· 2 min ago" ("Just now" under a minute, the clock time after an hour, on an earlier day its date before it in the page's language, #12485) and redraws every 30 s. No state, nothing drawn.

## What does the more menu hold?
- `menu` keys in this order, a group with no row left out, a line between: `open`, `fullscreen`; `copyLink`, `send`; `download`, `export`, `print`; `versions`; `own` (a list of {icon, label, onClick}); `help`, `delete` (rose). A key takes a function or {onClick, label, icon, count}. `pgDocHead.menuGroups()` is the pure order.
- A menu of one row is drawn as that row's icon button (`pgDocHead.singleRow()`); ⋯ is then drawn only for the phone.

## How does it look on a phone?
- Under 640 px (window media query, `pgDocHead.PHONE_QUERY`): 48 px; Back (Close becomes Back when no `back` is given), the name, the state's dot (words in the tooltip), the main button, ⋯. Undo and Redo are the menu's first rows, then the slot (in the menu while it is open; which press closes it: [[document-head-slot-in-menu]]), Share and Download.

## Where is it shown and tested?
- Design examples, pattern "Document head" (`pg_look_examples_doc_head_pattern()`, after "Copy button", also in the phone pane): six hosts `[data-pg-doc-head]` holding JSON options, built by `pgDocHead.mountAll()`.
- `tests/doc_head_test.php`: the pure parts in Node, the words (`pg_doc_head_words()`), the pattern.
