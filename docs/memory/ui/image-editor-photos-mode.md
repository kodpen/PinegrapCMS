---
name: image-editor-photos-mode
description: The Artifact Canvas Photo item's Photos mode (PP1): Free photos with topics and eight examples kept for the session, Your pictures, the states, a tile's press
module: image_editor
---

## How is the Photos mode put together?
- The mode bar, then the part Free photos: a search field ("Search free photos", 500 ms after typing), the topics Nature, Office, Food, City as a word row (`wordRow()`; label through the strings, the word asked in English, `M.OPENVERSE_TOPICS`), tiles in two columns (`.pgie-ovgrid`) with the creator's name under each, the row button More photos, the muted line "Only photos free of copyright are shown: CC0 and public domain."
- Then the part Your pictures: From this computer (`pickImports()`), From the site where `importApi()`, From Unsplash where the site has its key (`unsplashOffered()`, its dialog as Import opens it).
- Examples: the first opening with an empty field presses Nature and shows its first eight photos (`M.OPENVERSE_EXAMPLES`); More photos shows the rest of that answer, then asks the next page. A pressed topic shows its first eight the same way; a typed search lifts it and shows whole pages.
- Answers are kept in `sessionStorage` by word and page (`M.openverseKeep()`, key `pgie-openverse:<word>:<page>`; `M.openverseKept()` reads them back through `openverseRecord()`), so opening the mode again, or in another canvas of the session, asks nothing. A blocked store keeps them for that editor only.
- States in the tiles' place: "Searching…", "No photos found.", "Openverse is busy. Try again later." on a 429, "Openverse could not be reached."; no dialog. A phone's sheet shows the same parts.
- A tile press places the photo (`placeOpenverse()`), selects the layer and stays in Photos; the tile is busy (`aria-busy`) while the full size loads.

## Where is the code and the test?
- `Editor.panels.photos`, `loadOpenverse()`, `drawOpenverse()`, `moreOpenverse()`, `pickOpenverse()` in `pg_image_editor_openverse.js`; the topics, the examples' address and the kept answers in the model's OPENVERSE section.
- `tests/image_editor_openverse_test.php` (`examples_url`, `kept_answer`); the mode on each rail profile in `tests/image_editor_rail_test.php`.

Related: docs/memory/ui/image-editor-openverse.md, docs/memory/ui/image-editor-rail.md, docs/memory/ui/image-editor-panel-parts.md
