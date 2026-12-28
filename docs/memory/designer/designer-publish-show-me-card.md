---
name: designer-publish-show-me-card
description: The Publish check's card over the canvas after "Show me" or a press on a finding's path (PE4 #15277, board F): its parts, previous and next through the page's findings, when it goes
---

## What shows after "Show me"?
- The sheet closes and the element is selected with its options; a finding of the page opens Page Settings on the tab of its field (`designer-publish-page-settings-findings.md`; `_pcSelect()` in `assets/js/style_designer_publishcheck.js`). A press on a finding's path does the same without opening Page Settings.
- A card at the canvas's bottom right (`.sd-pc-walk`, inside `.sd-canvas-wrapper`, 320 px, radius 12, 16 px from the edges): "Publish check", the place "{i} / {n}", a close button, the finding's sentence, its how-to line (`_pcHow()`), previous and next, "Back to Publish". Under 576 px it takes the canvas's width less 12 px at each side.
- The bottom panel docks inside the wrapper: the card sits above it through `--sd-pc-under` (the wrapper's bottom less `#sd-canvas`'s), kept by a `ResizeObserver` while the card is up. Without it the panel's tab row covered the card's foot at 390 px.
- It replaced one line along the bottom of the canvas (before PE4), which went with any press elsewhere.

## What do previous and next walk through?
- `PgPublishFindings.walkList(shown, pressedId)`: the page's counted findings that name an element, in their order; a failed check is left out. "Show me" on a finding of the page keeps that one at its place. `walkAt(list, id, dir, was)` gives `{ index, total, finding }`, kept at the ends, where the button is dimmed; with both dimmed the focus goes to "Back to Publish". Tests: `tests/designer_publish_findings_test.php`.
- Each step first runs `check([key])`: the kept answer when the page did not change, else the page is checked again. So a finding put right in Options leaves the list at the next step: forward lands on the one after it, back on the one before.
- The step selects the next finding's element (`_sdSelectFound()`); a gone element gives the toast "The element is no longer on the page." and the card stays.

## When does it go?
- Escape (listened for in the editor's document and the canvas frame from the next turn), its close button, "Back to Publish" (reopens the sheet on this page's suggestions), and the sheet opening by any other way (`_pgPublishSheet()` calls the part's `away()`). Its markup, its one `keydown` listener per document and its `ResizeObserver` go with it (`_pcWalkOff()`).
- An Escape inside a window over the card (`dialog[open]`) is that window's and keeps the card; when Page Settings closes, the focus goes to the card's "Back to Publish". Before #20971 the Escape took the card, and the way back, away under the window.
- "Back to Publish" keeps the sheet's ticks and "Publish anyway" (`designer-publish-sheet-coming-back.md`).
- A press elsewhere, on the canvas or in Options, keeps it: the walk is used while editing.

## Where do its looks come from?
- The sheet's `--sdp-*` values, set on `.sd-pc-walk` as on `.sd-publish-sheet` (`assets/css/style_designer.css`); the icon buttons are `.sd-publish-x`, "Back to Publish" `.sd-publish-btn-line`.

Related: docs/memory/designer/designer-publish-check-results.md, docs/memory/designer/designer-publish-check-fix-ignore.md, docs/memory/designer/designer-publish-check-drawing.md
