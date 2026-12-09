---
name: bug-hunt-areas-workspace-find-bar
description: Bug hunt of Ctrl+F and the find and replace bar of the Workspace writing boxes (2026-12-09): Replace looped on its own words, Enter on the bar's buttons, Ctrl+H in the bar, matches out of view
---

## Which area was it?
- Ctrl+F and the find and replace bar of the Workspace writing boxes, landed the same day (HP3 #14686): `openFind()`, `findFold()` to `findPaint()`, `searchChannel()`, `channelHere()`, `findReplaceKey()` and `shortcut()` in `assets/js/workspace_editor.js`, the `.ws-find-*` rules of `backend.src.css`, the `find_*` labels in `includes/workspace/screen.php`.

## What was fixed?
- Replace stayed on the words it had just written when they held the query (a word's case changed without Match case, "cat" to "cats"): every press replaced the same place again ("catss"). It now goes on to the first match after its replacement (`findAfter()`).
- Enter on a focused button of the bar (Replace all, Match case, previous, next, Close) did nothing: the bar's keydown cancelled every Enter. Only Enter in the two fields is the bar's now.
- Ctrl+H in the bar's fields opened the browser's history (Windows, Linux) and Ctrl+F the browser's find. While the bar has the focus, Ctrl+H (Cmd+Option+F on a Mac) unfolds Replace with and focuses it, Ctrl+F selects the Find field.
- Next, previous and typing did not bring a match below the fold into view: the box's lines are text nodes beside `<br>`, so the node's parent scrolled into view was the box itself. `findReveal()` scrolls every scroller around the match by `findScrollBy()`, under a sticky bar.
- Tests: `tests/workspace_editor_find_test.php` (`find_after`, `find_scroll_by`, wiring), red first; headless Chromium on `workspace_editor.js` alone showed each of the four before and after.

## What read clean?
- `findFold()` (Turkish I forms, length kept), `findMatches()`, `findReplace()` over marks and line breaks, `findSegments()` skipping chips, cards and `[data-ws-skip]`, `findRange()` at node edges, one undo step per Replace and Replace all, Escape giving the focus back with the match selected, the mouse and resize rules, Ctrl+F in a message box opening the palette narrowed to the channel, the labels.

## What was left, and why?
- A whole-word switch: not built (the bar has Match case only); a new switch is a feature, not a fault.
- The `input` listener of a closed bar stays on its box until the next keystroke there and then clears the paint once; a bar open in another box loses its paint only if the first box is typed in without a click (which closes that bar). Too rare to change.
- The Replace with field keeps the Find field's right padding for a count it does not have: room, not a fault.
