---
name: designer-publish-sheet-pick-view
description: The Publish sheet's pick view: cards for the pages going on the site, the unchanged pages folded into one line, one main button with the page count, the More menu
---

## What does the pick view list first?
- "Going on the site" (`PgDesignerPublish.going()`): drafts, scheduled, held and version rows, new pages and changed pages on the site. A card each: box, name, one chip ("Changed", "New page" for a row with `fresh`, "Draft", "Scheduled", "New version", a held row's own label), "Compare" where a live page stands behind it.
- The card's second line: "No content rights", the Publish check's result (`designer-publish-check-results.md`), "Publish anyway".
- `fresh` comes from `_pgPublishRows()`: the page was never saved (`page_id` 0).

## Where are the unchanged pages?
- Folded into "{n} pages unchanged, on the site" ("1 page …" for one) with "Show all", which lists them as plain rows with no chip; "Hide" folds them again.
- Nothing changed: the line says "Nothing changed: every page is on the site as it is." and the rows are listed.
- "Select all" ticking an unchanged page, or "Back to Publish" to one, opens the fold.

## What is in the foot?
- One main button: "Publish" for one ticked page, "Publish {n} pages" for more (the label span `data-sdp-publish-label`), off when none is ticked or as `plan()` says.
- A "More" menu (`data-sdp-more`): "Save this page as a draft", "Save as a new version" with "The page on the site stays as it is." under it, and "Take every page of the design off the site" in the danger colour. An item not offered is hidden; with none, the menu goes. The result view shows Done only.
- The hold note stays above the foot.

## What did not change?
- Which pages open ticked, what Publish writes, held rows, blocking findings, "Publish anyway" and its reason, the one save (`designer-publish-sheet.md`).
- Built in the plan `designer-publish-ease` (step PE1).
