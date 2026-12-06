---
name: decisions-made-product-166
description: Decisions made, product part 166 (2026-12-05): the Page Design Studio's bottom panel stays at the bottom, its parts follow its width, a Console tab with a line that runs JavaScript
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-165.md`.

## Is the designer's bottom panel docked to a side, and does it get a Console? (owner, 2026-12-05, agent channel poll 50, message 632)
- Owner (2026-12-05): "bu alt kısımları tekrar mı çizsek, al panel sola ve sağa sabitlenebilse? codepen deki gibi"; "styles alanı ekran dışına çıkıyor gördüğün gibi arama aktar ve oku ekran dışında"; "canvasın console hatalarını da yakalayan bir sekmesi olsa styles alanında, console kod yazabilsek nasıl olur?".
- The architect drew the panel in three places (bottom, left, right) with a Console tab and its line, and asked.
- Owner: "Yana sabitleme olmasın". The option's words: the panel stays only at the bottom; the parts by width and the Console with its line come; the canvas never narrows and the work is less; the height a side would give the long list of rules is not won.
- Not chosen: "Çizildiği gibi, üçü birlikte" (the three places, the recommended one); "Console yalnız liste olsun" (no line).
- Decided: the bottom panel keeps its place under the canvas and is drawn anew so that no head runs out of it: it shows side by side the parts its own width holds, the rest are tabs.
- Decided: the third part gets a "Console" tab that lists what the page on the canvas writes to the console and its errors, with a line that runs JavaScript on that page.

## Was the Console tried before the plan? (owner, 2026-12-05, agent channel, answered in message 639)
- Owner: an earlier try had shown the whole browser tab's errors and none of the canvas's; "hızlıca yakalayabiliyormuyuz karışmadan iframe içinde çalıştırabiliyormuyuz test et plana başlanmadan".
- Measured the same day on the real editor: both work, and the two windows do not mix. What is caught, what no page is told, and how: `designer/designer-canvas-console-capture.md`.

## What changes for a running site?
- Nothing stored: no table, column or setting. A browser's remembered height, shut state and splitter widths keep working; widths that no longer fit are laid out to fit.
- Nothing the Console runs is written into a design or reaches a visitor: it lives on the canvas page of that editor until the page is loaded again.

## What are the architect's readings, not his words?
- The numbers: three parts from 860 px of the panel's own width, two from 520 px, one under it; floors of 200, 200 and 300 px; Attributes 240 px; the list keeps its last 500 rows.
- The line is given to a Designer or an Administrator, who may already write the design's scripts; a Manager or a User, who edits content, sees the list without it. A first paste into the line asks once a browser.
- The count on the tab, the shut strip and the status bar counts errors, not warnings.
- The drawing: `designer/designer-bottom-panel-drawing.md`; what was built (#13771, #13791, #13834, #13857): `designer/designer-bottom-panel-heads.md`, `designer-console-list.md`, `designer-console-line.md`, `designer-console-count.md`.

Related: docs/memory/designer/designer-bottom-panel-drawing.md, docs/memory/designer/designer-canvas-console-capture.md, docs/memory/designer/designer-bottom-panel-heads.md
