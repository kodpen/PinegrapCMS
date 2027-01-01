---
name: designer-publish-sheet-pick-view
description: The Publish sheet's pick view: the head's counting line, cards for the pages going on the site, the unchanged pages in one row, one main button with the page count, the More menu, the phone sheet
---

## What is in the head?
- A tile with the rocket, "Publish" and one line that counts (`data-sdp-count`): "1 page changed since the last publish", "{n} pages to publish" ("1 page to publish" for one ticked of several), "{n} pages to publish, {b} held back by a blocking finding" ("1 page to publish, …"; `countLine()`), "Only the styles or settings of the design have changed", "Nothing has changed since the last publish". The old sentence about checked pages is gone.

## What does the pick view list first?
- "Going on the site" with its count (`PgDesignerPublish.going()`: drafts, scheduled, held and version rows, new pages, changed pages on the site), and "Select all" at the head's right end for more than one row; it ticks or unticks only these rows.
- A card each: box, name, one state pill with a dot ("Changed" amber, "New page" for a row with `fresh` and "New version" blue, "Draft" and "Scheduled" grey, a held row's own label grey), and "Compare" as a named button on every row with a live page behind it.
- The card's second line: "No content rights", the Publish check's result (`designer-publish-check-results.md`), "Publish anyway". A blocking page: box off and dashed, name dimmed.
- `fresh` comes from `_pgPublishRows()`: the page was never saved (`page_id` 0).

## Where are the unchanged pages?
- One row "{n} pages unchanged, on the site" ("1 page …" for one), the count in bold, with "Show all" / "Hide"; opened, plain 30 px rows with the box and the name.
- Nothing changed: the row is open. "Back to Publish" to an unchanged page opens it too.

## What is in the foot?
- "More", a quiet button opening a menu upwards (`data-sdp-more`): "Save this page as a draft", "Save as a new version" with "The layout of the page on the site stays as it is." and the line on the design's styles (`designer-new-version-styles.md`) under it, a divider, "Take every page of the design off the site" in the danger colour. An item shows only when its action is offered; with none, the button goes. The result view shows Done only.
- "Checking {n} pages…" beside the main button, afterwards "{n} pages could not be checked" with "Check again" when some got no answer (`designer-publish-check-queue.md`).
- The main button: "Publish" for one ticked page, "Publish {n} pages" for more (`data-sdp-publish-label`), dimmed with none ticked or as `plan()` says; lit with none ticked when the design's styles or settings changed (`bridge.design()`), as every save writes them.
- The hold note and the line on those styles stay above the foot; the result names them too.

## How is it drawn?
- On the Studio's own values, as variables on `.sd-publish-sheet` in `style_designer.css` (the values: `designer-publish-check-drawing.md`): window 560 px, radius 14, cards radius 10, buttons 28 px, the main one 32 px, the menu 330 px. No inline colours on the dialog.
- Under 576 px the window is a sheet from the bottom edge, 16 px from each side; Compare shows its icon alone, its name the tooltip and accessible name.

## What did not change?
- Which pages open ticked, what Publish writes, held rows, blocking findings, "Publish anyway" and its reason, the one save (`designer-publish-sheet.md`). Built in #15266 (plan `designer-publish-ease` step PE1, boards B, C and G).
