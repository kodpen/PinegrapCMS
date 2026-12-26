---
name: designer-publish-sheet-coming-back
description: What the Publish sheet keeps after "Show me" and "Back to Publish": ticks, unticks, "Publish anyway" and its reason, and when a new blocking finding takes "Publish anyway" away
---

## What does "Back to Publish" keep?
- The ticks and unticks made by hand (`hand`), "Publish anyway" and its reason (`anyway`), in `assets/js/pg_designer_publish.js`. `cameBack(rows, hand, anyway)` puts them over the default ticks. Before #20971 "Show me" lost them all; the page's name was kept already.
- They live in the open editor only, nothing is stored. The "Publish" button (`open()` without `reopen`) starts fresh.

## When does "Publish anyway" not come back?
- The page is checked again on return, and `anywayStays(row, blocks, accepted)` compares its blocking findings (their ids, `sum.blocks`) with those shown when the reason was last written (`accepted`):
  - the same or fewer: it stays, with its reason;
  - one that was not there: the page is unticked and the new block shown, as the person never accepted it. The typed reason waits in its box (`typed`) for the next press on "Publish anyway";
  - none: it is dropped and the page is ticked, unless unticked by hand. A held row (`designer-publish-sheet-held-row.md`) keeps it: its hold is no finding.

## Where is the focus after "Back"?
- On the page's suggestions button in the pick view; a row without one (a single blocking finding) takes it on its first control.

Tests: `tests/designer_publish_sheet_test.php`; in a browser, by hand, `node tests/js/designer_publish_focus.js`.

Related: docs/memory/designer/designer-publish-show-me-card.md, docs/memory/designer/designer-publish-sheet-suggestions.md
