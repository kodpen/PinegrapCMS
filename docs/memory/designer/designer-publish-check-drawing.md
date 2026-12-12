---
name: designer-publish-check-drawing
description: The two drawings of the Publish sheet and its Publish check (PC4/PC5 boards P1-P7, plan designer-publish-ease boards A-G): where they are in git, what the owner said, what was built differently
---

## Where are the drawings?
- Both are built and removed; they live in git only. The Publish check's: `designer/designer-publish-check-drawing/publish-check.html` at `592ad1f18a`, boards P1 to P7 (steps PC4 #11577, PC5 #11607). The sheet made easier: `designer/designer-publish-ease-drawing/publish-ease.html` at `4441a8dfb8`, boards A to G (PE1 #15266, PE2 #15269, PE3 #15271, PE4 #15277).
- Each had a `-dark.jpg` and a `-light.jpg` picture; `drawing.css` sat on top of `ui/look-sheet/sheet.css`. Names, counts, paths and weight figures in them are examples.

## What does the sheet look like now?
- Not as P1 to P7 draw it. The second drawing replaced their rows (a result tag with a chevron at the row's end, the findings opened under the row, five group heads always listed, "Publish selected", one line over the canvas).
- As built: the pick view (`designer-publish-sheet-pick-view.md`), the result after publishing (`designer-publish-sheet-view-page.md`), the suggestions view (`designer-publish-sheet-suggestions.md`), the card over the canvas (`designer-publish-show-me-card.md`); Fix, Ignore and Weight from P5 to P7 still hold (`designer-publish-check-fix-ignore.md`).

## Which values is the sheet drawn on?
- The Page Design Studio's own, dark in both themes, as variables on `.sd-publish-sheet` and `.sd-pc-walk` in `assets/css/style_designer.css` (`--sdp-*`): ground `#171b21`, raised `#1f242c` / `#262c36`, field `#11151a`, lines `#2a313b` / `#343c48`, text `#e8ebf0`, labels `#aab3bf`, quiet `#8c96a4`, accent `#5b9bff`, filled button `#2563eb`, amber `#f5b54a`, green `#3ecf8e`, red `#ff6b6b`.
- Window 560 px, `#1b2027`, radius 14; cards radius 10; buttons 28 px high, the main one 32 px; the More menu 330 px, radius 12. No inline colours.
- The Studio's own parts: the segmented row, the menu, the quiet and the filled button, the icon button. New with the sheet: the page card, the state pill with a dot, the result line, the unchanged-pages row, the result tile and address row, the finding card with its tile, the heading chooser, the card over the canvas.

## What did the owner say about the drawing?
- Owner (2026-12-12), on a first drawing of the easier sheet made outside the Studio's values: "1. modern değil, 2. si site tasarım diline çok aykırı bir dil olmuş. birde sayfaları karşılaştırma düğmelerini göremedim". It was withdrawn; nothing was copied from it. Compare became a named button on every row.
- Owner (2026-12-12), shown the redrawn one: "bu şekilde onaylıyorum". The decision: `workflow/decisions-made-product-219.md`.

## What did neither drawing add?
- Nothing on the designer's bars: no button on the page bar, the canvas bar or a panel's head, no menu or palette row (`designer-light-and-simple.md`). The sheet opens as before; the check runs only in it.
