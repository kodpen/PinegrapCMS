---
name: workspace-editor-find-replace
description: Ctrl+F in Workspace writing boxes (the channel's search in a message box), find and replace on Ctrl+H as a bar of the box (openFind()), matches, replacements and undo
---

## What does Ctrl+F do in a writing box?
- In a channel's or discussion's message box: the search palette narrowed to that channel (`searchChannel()`, `PGWsPalette.open({ scope: 'here' })`, discussions included, `workspace-channel-search-scope.md`), whatever the box holds; a one-line selection goes in as its words. Since #14686.
- A message box: the Editor whose Enter sends while `PGWsKit.here()` names a channel (`channelHere()`); without the palette it finds in the box.
- Notes, the expanded box ("Aa"), drawers' boxes and `richField()`: Ctrl+F opens find and replace in the box, as before.
- Table cells, one-line fields and the rest of the page keep the browser's own find.

## Which key opens find and replace?
- Ctrl+H in every Editor, Cmd+Option+F on a Mac (`findReplaceKey()`), opened with the Replace with row unfolded. Not Cmd+Shift+H: on a Mac that is the highlight, and Cmd+H hides the application.
- The shortcut sheet (Ctrl+/, `shortcutRows(send, editor, channel, mac)`) lists Ctrl+F as "Search in this channel" in a message box, "Find in the text" elsewhere, then "Find and replace" on its key; `keyLabel()` writes Alt as ⌥ on a Mac.

## What does the bar hold?
- `form.ws-find-bar` `role="search"`, in the `tip` slot: the message box's first row (first child of `.ws-composer`, out to its edges); elsewhere inserted before the text with `is-sticky`, so it stays in view while the text scrolls. No floating tip since #14686.
- Row one (`.ws-find-row`): the Find field with `bi-search` and the count inside it, previous, next, Match case (`bi-alphabet-uppercase`, `aria-pressed`), "Search in #channel" (message box only, while nothing matches), "Replace" (`aria-expanded`, unfolds row two), Close.
- Row two, folded until Replace is pressed: Replace with, Replace, Replace all.
- A phone (under 576 px): the bar is a card over the field's row; rows wrap, the field on a line of its own, Replace as its icon.
- Find prefilled with a one-line selection, else the last query. Enter in Find: next match, Shift+Enter: the one before; Enter in Replace with replaces; Enter on a button presses it. Escape or Close: focus back in the box, the current match selected. A click in the text or a resize keeps the bar; a click elsewhere closes it.
- Query, replacement and Match case stay on the Editor (`findQuery`, `findReplacement`, `findCase`).

## How are matches found and shown?
- `findSegments()` lists the text nodes; a `<br>`, a block's edge, a chip, a card or `[data-ws-skip]` is a `\n` piece with no node, never crossed or changed. `findMatches(text, query, matchCase)` gives non-overlapping [start, end]; without Match case `findFold()` compares letters one for one, Turkish I, İ, ı and i all as i.
- Painted with the CSS Custom Highlight API (`::highlight(ws-find)`, `::highlight(ws-find-current)` in `backend.src.css`); without it nothing is painted, the count still works.

## How is a replacement made?
- `findReplace(segments, matches, replacement)` writes the new words into the piece a match starts in and cuts the rest from the pieces after it, so marks stay; an emptied node and an emptied mark go. Inside `editor.change()`: Replace and Replace all are one undo step each. Replace goes on past its own words (`findAfter()`).

## Where are the labels?
- `find_*` keys in `ws_editor_js_strings()` (`includes/workspace/screen.php`), with `find_in_channel` ("Search in #{var:1}"), `find_channel`, `find_and_replace`.

## How was it checked?
- `tests/workspace_editor_find_test.php`: `findFold()`, `findMatches()`, `findReplace()`, `findAfter()`, `findScrollBy()`, `findReplaceKey()` under Node, and the wiring.

Related: docs/memory/workflow/bug-hunt-areas-workspace-find-bar.md, docs/memory/workspace/workspace-editor-link-keys.md, docs/memory/workspace/workspace-composer-later.md, docs/memory/workspace/workspace-channel-search-scope.md
