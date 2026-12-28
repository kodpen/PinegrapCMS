---
name: workspace-search-screens
description: The Workspace's search box (Ctrl+K) finds the panel's screens and settings as its last group: one list with the panel's box, by the reader's rights, what it costs, where it is left out
module: panel_screens
---

## What does it find, and for whom?
- "Screens and settings", the last group, under "Create" too: the lines the panel's own Ctrl+K box finds for the same person, in the same order, six at once and "Show all (n)".
- One source: `window.pgPanelScreens` of `assets/js/pg_panel_search.js` (`list()`, `group()`, `choose()`). `list()` asks `backend_search` with no words, which answers with the screens the reader's gates let through (`ui/command-palette-chips.md`) and searches no record. A screen the reader may not open is never sent, so neither its name nor its number shows.
- The match and the fold are the panel's (`screenRank()`, `pgFoldTR()`): "KISA", "kısa" and "kisa" find "Kısa Bağlantılar". From two letters, as the rest of this box.

## What does it cost?
- One request an opening of the box, none a search: the words are matched in the browser. It is read again at each opening, as rights change. Measured on a sandbox: about 11 ms, 20 queries, most of them every request's own start; the search itself (`ws_palette`, about 18 ms) is unchanged.
- It holds nothing back: when the list is later than the search's answer, the lines found are drawn at once and the group joins them below (`later` of `ui/search-window.md`). "Show more" pressed before it comes does not drop it (#22475). It is waited for only where nothing else was found. A list that failed is left out and asked for again with the next words.

## Where is it left out?
- After `#`, `@` or `/`, with another kind picked and with "Only in #channel". Its own filter chip searches it alone and asks the Workspace's server nothing; there a failure is said.
- `ws_palette_search()` knows no such group, on purpose: `GET /workspace/search` and an assistant's search ask that function. The guest page has no search box, and `backend_search` answers signed-in panel accounts only.

## What does a line open?
- What it opens in the panel, once the window has closed: a setting its dialog over the Workspace screen, "Keyboard Shortcuts" its dialog, a screen in the same tab.

Tests: `tests/workspace_palette_screens_test.php`. Related: docs/memory/ui/search-window.md, docs/memory/ui/command-palette-chips.md, docs/memory/workspace/workspace-search-hunt.md
