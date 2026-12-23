---
name: designer-publish-sheet-name-field
description: The Publish sheet asks a page without a name for its name on the page's own card: when the field shows, what Publish does while one is empty, which pages count
---

## What does the sheet do with a page without a name?
- Its card says "This page needs a name" in place of "Ready to publish" and has the field "Page name" under it ("The name is also the page's address on the site."). What is typed is the page's name at once: the card, the tab and Page Settings show it.
- Publish while a page has no name saves nothing: the pick view shows and the focus goes to the first empty field (from the suggestions view too).
- With nothing to save the main button is off, as before; the card still says what is missing.
- The field stays until the sheet is opened again, so a name the server refuses (already in use, a character it cannot take) is corrected in the same place.
- The field under a card (this one and the reason of "Publish anyway") is dark in both schemes of the panel: it takes the sheet's own colours in `style_designer.css`; in the light scheme it was a white box before.

## Which pages count?
- Every page the save would write, ticked or not: the save is the whole design and the server refuses all of it for one empty name. A saved page on the site that is held out of the save does not count (`PgDesignerPublish.nameless()`).
- "New Page" is only the words shown for an empty name; `_pgPublishRows()` says so with `unnamed`, and `bridge.naming` holds the words and the setter.

## What was the symptom?
- The first page made with Forms, "New form" read "New Page · Draft · Ready to publish", then Publish was refused with "Page name is required." and nothing led to the name (issue #18286). The server's refusal stays.

Related: docs/memory/designer/designer-publish-overview.md, docs/memory/designer/designer-publish-sheet-pick-view.md
