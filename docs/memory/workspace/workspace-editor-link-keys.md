---
name: workspace-editor-link-keys
description: The link tip's Text field (linkText()), the Ctrl+/ shortcut sheet (openKeys(), shortcutRows(), keyLabel()) of the Workspace writing boxes since #2101, and the selection bar acting on click
---
## What does the link tip's Text field do?
- `openLink()` shows a Text field above the address, filled with the selection's words or the clicked link's own. `linkText(typed, shown, url)` decides: the same words (spacing aside) keep the selection or link as it is (marks, chips: `linkRange()`); other words replace it as one `<a>`; an empty field, or a caret, takes the address (without `mailto:`). An edited link's words change inside `changed()`, so one Ctrl+Z reverts address and words.

## Where can a person add a link in a note?
- Since PR #18166 (#18114): the Link tool beside Table in My Notes' row (in "More tools" where the row folds) and in a channel note's row, and "Link" in the "/" list; before, only the bar over selected words and Ctrl+K. All go through `format('link')` → `openLink()`: selected words are prefilled, with none the words and the address are asked and put in at the caret.
- `caretRect()` places the tip: a caret on an empty line has no box, so the letter or node beside it, else the box's first line, is used (the tip opened in the screen's corner). Escape puts the caret or selection back where it was, not at the start.
- The channel message box has no link row in its Insert menu; there the bar and Ctrl+K do it.
- A resize (a tablet turned, a keyboard that shrinks the window) keeps the tip and what is typed: the listener calls the tip's `wsPlace()`, set in `openLink()` and `openKeys()`. Before, it closed and the address was lost.

## What does Ctrl+/ open?
- `shortcut()` catches Ctrl/Cmd+/ (`key === '/'`, a shifted key on Turkish Q, or the keypad's /) on every surface and opens `openKeys()`: a sheet in the `tip` slot (`ws-link-tip ws-keys-sheet`, `role="dialog"`) listing `shortcutRows()`: B, I, Shift+X, Shift+H, E, K, Z, Y, then Enter/Shift+Enter (Enter sends where the Editor has `onEnter` and no touch screen; none on table cells).
- After them: Ctrl+F in an Editor (the channel's search in a message box) and find and replace on Ctrl+H, Cmd+Option+F on a Mac (`workspace-editor-find-replace.md`), then Ctrl+/.
- Keys written by `keyLabel()` as the toolbar titles (⌘ and ⌥ on a Mac). Escape or its close button puts the focus and caret back on the surface; a click outside closes it. Labels `keys_*` in `ws_editor_js_strings()`.
- Ctrl/Cmd+B, I, E, K without Shift and Shift+X, Shift+H (`markKey()`; Ctrl+Shift+B, I, E, K stay the browser's: bookmarks bar, developer tools, console; PR #17093), the selection bar, the browser's `formatBold/Italic/StrikeThrough` and table and checklist cells go through `formatSurface()`.

## When does a tool on the selection bar act?
- On click (`showBar()` in `workspace_editor.js`); its mousedown is only prevented, so the selection stays where it is, as on the row under the box. Before, the mark or link tip ran inside mousedown: a press could not be slid off and a click-only activation (a screen reader's) did nothing (#3297).

## How was it checked?
- `tests/workspace_editor_link_keys_test.php` runs `linkText()`, `keyLabel()`, `shortcutRows()` under Node and holds the wiring. Headless Chromium on `workspace_editor.js` alone: a caret link takes the address, a selection prefills and is replaced by new words, an edited link's words revert with one undo, the sheet takes the focus and Escape gives it back. Not Safari, Firefox or a phone.

Related: docs/memory/workspace/workspace-editor-toolbar.md
