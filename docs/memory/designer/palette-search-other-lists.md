---
name: palette-search-other-lists
description: The designer palette's search in all four lists (Components, Blocks, Shared, System): the line under the results that names the other lists holding the word and opens them, what counts
---

## How does a search tell where else the word is?
- Each list keeps its own search box: Search components, Search blocks, Search shared components, Search system widgets. The last two are new; their lists had none.
- Under the results "In other lists" names every other list that holds the word, each a button ("System: 1 result"). A press opens that list with the word in its box and the focus there. Going back, the first list still holds the word. A list with no result of its own says "No results in this list." first.
- Symptom fixed (#18936): "Veri" under Components listed only Form › CAPTCHA; the Data widget ("Veri") stands under System and nothing said so.

## How is it built?
- `_sdPalQueryWords()` and `_sdPalRowHit()` (pure) hold the match rule for every list: every word, any order, one or two letters only at the start of a word. `_sdPalSearchApply()` filters one list and `_sdPalSearchElsewhere()` draws the line (`style_designer.src.js`).
- The count is of rows in the document. The Recently used and Favourites strips are left out: they repeat rows of the lists.
- The Shared and System lists come from the server and "My library" from its part: the first search asks for them once, and the line is drawn again when they arrive.
- A list the person cannot open is not named: no Blocks without Bootstrap, no Shared or System in content mode.
- Shared and System rows are found by name, a widget also by its kind, in Turkish and English.
- Shared and System rows are redrawn on each opening: the search is applied again after the drawing. While a word is typed their folded "Site-wide" group is open and its toggle rests.
- In select mode "Select all" and "Select unused" take only the rows the search shows.

## Tests?
- `tests/designer_palette_search_test.php`.

Related: docs/memory/designer/designer-palette-tabs-and-blocks.md, docs/memory/designer/palette-lists-keyboard.md
