---
name: image-editor-photos-mode
description: The Artifact Canvas Photo item's Photos mode (PP1): Free photos with topics and eight examples kept for the session, Your pictures, the states, a tile's press
module: image_editor
---

## How is the Photos mode put together?
- The mode bar, then the part Free photos: a search field ("Search free photos", 500 ms after typing), the topics Nature, Office, Food, City as a word row (`wordRow()`; label through the strings, the word asked in English, `M.OPENVERSE_TOPICS`).
- Under them tiles in two columns (`.pgie-ovgrid`) with the creator's name under each ("Photo by … on …", linked, under one with `credit_required`), the row button More photos, "Made using Openverse" while one of its photos is shown, the muted line "Each photo's credit stays with its picture on the canvas."
- Then the part Your pictures: From this computer (`pickImports()`), From the site where `importApi()`, From Unsplash where the site has its key (`unsplashOffered()`, its dialog as Import opens it).
- Examples: the first opening with an empty field presses Nature and shows its first eight photos (`M.OPENVERSE_EXAMPLES`); More photos shows the rest of that answer, then asks the next page. A pressed topic shows its first eight the same way; a typed search lifts it and shows whole pages.
- An emptied field (spaces alone are empty) presses again the topic pressed before the typing, Nature when there was none, and shows its tiles from the kept answer with no new call; no message line. Architect (2026-12-18, agent channel message 3748). The tiles' place is never empty: tiles or one of the states.
- Answers are kept in `sessionStorage` by word and page (`M.openverseKeep()`, key `pgie-photos:<word>:<page>`; `M.openverseKept()` reads them back through `openverseRecord()`), so opening the mode again, or in another canvas of the session, asks nothing. A blocked store keeps them for that editor only.
- States: "Searching…", "No photos found.", "Free photos cannot be searched for now. Try again later." (held back or no connection); above the tiles for a new search, under them for a next page; no dialog. A phone's sheet shows the same parts.
- The photos shown stay until an answer replaces them, so a refused search takes none away; they answer the earlier word, so no next page is offered under them.
- A refused first page is asked again when the mode is shown again, e.g. from Frame back to Photos: the kept answer if there is one, else one call. Before #16527 the stale busy line stayed and nothing was asked.
- A refused next page keeps the photos shown, puts the state under them and keeps More photos, which asks that page again. Before #16527 More photos was hidden and the page could not be retried.
- Words typed and not asked yet stand in the state (`typed`, `timer`), so a photo that lands meanwhile loses none. Escape empties a filled field; every other key reaches the editor (Ctrl+S saves).
- A tile press places the photo (`placeOpenverse()`), selects the layer and stays in Photos; the tile is busy (`aria-busy`) while the full size loads. Tiles drawn again keep the keyboard focus on their photo; More photos, hidden while it asks, gives it to the last tile.

## Where is the code and the test?
- `Editor.panels.photos`, `stepOpenverse()`, `loadOpenverse()`, `drawOpenverse()`, `moreOpenverse()`, `pickOpenverse()` in `pg_image_editor_openverse.js`; the topics, the kept answers, the mode's changes (`M.openverseStep()`: open, topic, search, more; `M.openverseMoreOffered()`) and the fields an ask, an answer and a refusal set (`openverseAsked()`, `openverseAnswered()`, `openverseRefused()`) in the model's OPENVERSE section.
- `tests/image_editor_openverse_test.php` (`topics`, `kept_answer`, `cleared_search`, `open_after_busy`, `more_after_busy`); the mode on each rail profile in `tests/image_editor_rail_test.php`.

Related: docs/memory/ui/image-editor-openverse.md, docs/memory/ui/image-editor-rail.md, docs/memory/ui/image-editor-panel-parts.md
