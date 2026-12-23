---
name: search-window
description: The panel's search window (pg_search_window.js, pgSearchWindow()): what its caller hands in, the answer's shape, keys and states, how words are marked, its colour, who stands on it
module: panel_screens
---

## What is it, and who calls it?
- `assets/js/pg_search_window.js` (`window.pgSearchWindow(options)`): the dialog, field, filter rows, list, keys, marks, group headings and states of a searching box. It knows no action, no record kind and nothing of the Workspace (`tests/search_window_js_test.php` refuses a `ws-` name in it).
- Its callers: the panel's Ctrl+K box, `pg_panel_search.js` (`command-palette.md`), and the Workspace's, `workspace_palette.js`, which keeps what is its own: the kinds, "Only in #channel", the last five searches, the `ws_palette` action and what each line opens.
- The Workspace's box also finds the panel's screens and settings: `workspace/workspace-search-screens.md`.
- Why one script: `workflow/decisions-made-product-279.md`.

## What does a caller hand in?
- The file's head lists the options and the answer's shape. In short: `source(typed)` gives a Promise of the answer, `before()` the answer of the empty field, `refuse(typed)` the words shown instead of asking, `filters()` the rows of filters, `choose(item, how)` a function run once the window has closed; nothing returned keeps the window open.
- `face(item)` and `side(item)` give a node in place of the icon and one at the line's end; the window draws them and does not know what they are.
- `box.query('words')` writes into the field and searches; `box.query()` reads it.
- A group's `more` (`{label, load}`) draws a last line under it, reached by the arrows and Enter. `load()` gives a Promise of the next lines; the first new one is active. A failure stands above the line, which asks again. It is not counted aloud, but the heading's number and the spoken count read "8+" while it stands. A press leaves the focus in the field.
- An answer's `later` is a Promise of further groups: they are drawn under the others when they come, the active line stays, a failure leaves them out.

## Where is it loaded?
- In `backend.min.js`, on every panel screen, the Workspace's too, before `pg_panel_search.js` (`includes/asset_lists/js/backend.txt`). A source sits in one bundle only (`core/js-bundles.md`).
- It calls `pgFoldTR()`, `pgPanelSearchFailText()` and `pgUI.dialog` of the panel's own scripts.

## How are the found words marked?
- `fold()` folds letter by letter through `pgFoldTR()` and keeps, for each folded character, where its letter starts and ends in the text. A fold that keeps the length would not do: `pgFoldTR()` drops U+0307, and "i" + U+0307 or "s" + U+0327 is one letter written as two.
- So "istanbul" marks "İstanbul", composed or not, and "cagla" marks "Çağla". Before, a browser not in Turkish marked nothing in a text holding "İ".

## Which states does it have?
- Waiting: an answer slower than 200 ms turns the magnifier into a spinner and sets `aria-busy`; the lines of the words before stay, and an empty list says "Searching…". Enter opens nothing until the answer is drawn.
- Failed: `pgPanelSearchFailText()`, the server's reason or the caller's words, an alert. A request that never arrived rejects with a TypeError in the browser's English; the caller's words are shown instead.
- Esc: the browser empties a filled search field first, the second Esc closes.

## What about its look?
- `.pg-search-window-*` in `backend.src.css`. The colour is `--pg-search-window-accent`: `--ws-accent` where it is set (ids starting with `ws-`), else the panel's `--pg-primary-ink`, each with its dark value. A new rule reads this one, never `--ws-accent` (`tests/search_window_js_test.php`).
- The field has no focus ring: the head frames it.
- `.ws-palette-mark` stays beside `.pg-search-window-mark`: the # picker of `workspace.js` (`hashMarked()`) uses it.
- The filter chips are the window's own class, no `btn` (`look-new-parts.md`).

Related: docs/memory/workspace/workspace-search-screens.md, docs/memory/ui/search-boxes-merge-proposal.md, docs/memory/workspace/workspace-search-hunt.md, docs/memory/workspace/workspace-text-fold.md
