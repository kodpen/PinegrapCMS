---
name: workspace-memory-tab
description: The rows of the Memory screen (GM3a, MS3): folding project headings, the search box, a row's columns, Move, ws_memory_list's answer
---

## Why does it look like this?
- Owner (2026-11-19, with a picture of the Claude app's memory list): project headings that fold, under each a row per record. Built in GM3a (#10425); the cards' grid of CL3 (#8703) is gone. The tabs over the rows, and who sees which: `memory-screen.md`.

## What does ws_memory_list answer?
- `tabs`, `search` (true when the words given held one) and `part` (`ws_memory_panel_part()`): `key` (`general` | `channel` | `person`), `can_post`, `read_only`, `can_move`, `count`, `more` (a search found more than it shows), `groups` (`ws_memory_groups()`: projects A–Z with case aside, No project last, each group's records pinned first then newest).
- Every record carries `first_line` (`ws_memory_panel_line()`: without a search `ws_memory_first_line()`, the first non-blank line, spaces folded, cut at 160 characters with "…").
- `can_move`: an agent channel's own records, for whoever writes the general memory.

## How does the search work?
- A `pg-toolbar` with the search box (Search the memory, `ws-bar-search`) and New record (MS3, #11882). It searches the open tab and its words stay when another tab is opened. Typing waits 300 ms, then `ws_memory_list` is asked again with `search=<words>`; an answer overtaken by a newer one is dropped.
- The server matches as the API search does (`ws_memory_search_page()`, `channel-memory-search.md`): every word in the title, text or tags, the expired records too, `WS_MEMORY_PANEL_SEARCH` (100) records at most; `more` true adds "Only the first matches are shown. Add a word to narrow them.".
- With a search a row's line is the text around the first word found, without one the first line. No hit says No entry holds these words. The form's project list is kept per tab from the last list without a search.

## How are headings and rows drawn?
- `section.ws-memory-part`, a card: the tab's first line, then `details.ws-memory-project` per project, open; a fold is kept while the screen stays open (`folded`, not stored). Its summary: chevron (turns 90° open), the name or No project, the count as a `pg-pill`.
- `.ws-memory-row`, a grid: pin mark, name (New and Expired pills; an expired row at 75% opacity), the first line (the whole text as its title), tags as `pg-pill`, the change date (author, changer and expiry in its title), who wrote it last, Move to the general memory (`ws_memory_move`, asks first). The whole row opens the drawer; the name is the button the keyboard takes. Below a 40rem pane (`container-type` on `.ws-memory`) tags and date go under the name.
- An empty tab: one sentence and an example of a good record in its `.ws-empty`.

## What does the drawer hold?
- `workspace-memory-form-drawer.md`.

## How is it tested?
- `tests/workspace_memory_screen_test.php`, `tests/workspace_channel_memory_test.php` (`first_line`, `groups`), `tests/workspace_memory_search_test.php`, `tests/workspace_channel_look_test.php` (`test_workspace_channel_panes_memory_is_rows_under_projects`).
