---
name: canvas-photo-panel-screens
description: Plan canvas-photo-panel, step PP1: the Photos mode of the Artifact Canvas's Photo item, its parts in order, the example photos, the words and the states
---

## How is the Photos mode put together? (PP1)
- The Photo item's panel: the mode bar first, no title row (`ui/image-editor-panel-parts.md`). Photos is its first mode, label "Photos".
- Part "Free photos", in this order: a search field (label "Search free photos", waiting 500 ms as the box did); a word row of four topics, Nature, Office, Food, City (`wordRow()`; four, so they stay buttons; the label through the strings, the word asked in English); the tiles in two columns, the creator's name under each; the row button "More photos"; one muted line, "Only photos free of copyright are shown: CC0 and public domain."
- Examples: the first time the mode opens with an empty field, Nature is pressed and its first eight tiles show. More photos shows the rest of that answer, then asks the next page. A typed search lifts the pressed topic.
- Architect (2026-12-18, agent channel message 3748): an emptied field (spaces alone are empty) brings back the topic pressed before the typing, Nature when there was none, from the kept answer and with no new call. The tiles' place is never left empty: it holds tiles or one of the states below.
- The examples cost one keyless call, built as a search's (`M.openverseListUrl()`). Answers are kept in `sessionStorage` by word and page, as the records `M.openverseRecord()` keeps, so opening the mode again asks nothing.
- Part "Your pictures": the row buttons "From this computer" and "From the site" (Import's own functions and gates), and "From Unsplash" where the site has its key, opening its dialog as Import does (`ui/image-editor-unsplash.md`).
- A press on a tile places the photo as the box's pick did (`placeOpenverse()`), selects the layer and stays in Photos; the tile is busy while the full size loads.
- States, in the tiles' place and in the box's own words: searching, nothing found, "Openverse is busy. Try again later." on a 429, no answer. No dialog. A phone's sheet shows the same parts.

Related: docs/memory/plans/canvas-photo-panel.md, docs/memory/plans/canvas-photo-panel-layer.md, docs/memory/ui/image-editor-openverse.md, docs/memory/ui/image-editor-panel-parts.md
