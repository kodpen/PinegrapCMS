---
name: data-site-access-summary
description: The Site access tab's summary card, ready set-ups and missing lines (DSA2): the sentence's rule, the six set-ups' levels, the PHP and script twins and their test
module: data_site_tab
---

## What does the summary card say?
- One sentence from the four levels, built by `pg_data_site_summary()` (`includes/fn/data_site_tab.php`): a run of side-by-side permissions with one audience is one sentence ("Members can add rows, update and delete their own rows."); the closed ones come last in one ("Updating and deleting are closed."); all closed: "No page can use this table."
- "Named people" with nobody named counts as closed in the sentence and as missing. Two "Named people" permissions join only when the same people are named.
- Members on Update or Delete say "their own rows", named people "every row". Words use "can" so one template fits every subject (Everyone, Members, 1 person, N people).
- Pill and tile: Closed (grey lock) while every level is Nobody, Open (teal globe), "N missing" (amber globe) while anything is missing.

## What counts as missing?
- Four cases, in this order: a permission at "Named people" with nobody named (a line per permission); View open and no "Sees" box ticked; Add or Update open and no "Fills in" box ticked (one line); a stored fixed value its column can no longer hold (a line per column, key `fixed`, `data-site-fixed-stale.md`). Each line links to its place: the picker, the first box of its list, or the opened "Fixed values".
- They never stop a save; `site_save`'s checks are unchanged.

## What are the ready set-ups?
- `pg_data_site_preset_levels()`: closed 0/0/0/0, list 3/0/0/0, signups ("Sign-ups", Turkish "Başvuru") 0/3/0/0, members 2/2/2/2, board 3/2/2/2 (view/add/update/delete); custom is any other mix.
- The chosen card is read from the levels (`pg_data_site_preset_of()`), never stored. The cards and the summary stand before the form, so their radios (`ws_site_preset`) are not posted.
- A card pressed sets the four scales; an empty "Sees" list is ticked whole when View opens, an empty "Fills in" list when Add or Update opens (a column with a fixed value left out). "Custom" pressed changes nothing: the card the levels fit is chosen again.
- On a phone the cards slide in one row (148 px); the chosen one is scrolled into view when the row shows.

## How are the PHP and the script kept equal?
- `summary()` and `presetOf()` in `assets/js/pg_data_site_tab.js` (`window.PGDataSiteTab`) are the twins; the words come from the page (`pg_data_site_summary_words()`, `data-ws-site-words`), the stale columns' names from `data-ws-site-stale` and the set-ups' levels from `data-ws-site-presets`.
- `tests/data_site_summary_test.php` runs both in Node over every mix of levels (144) with four people and tick variants and compares the whole answer; a change to one side is made to the other in the same PR.

Related: docs/memory/workspace/data-site-access-tab.md, docs/memory/workspace/data-site-access-drawing.md
