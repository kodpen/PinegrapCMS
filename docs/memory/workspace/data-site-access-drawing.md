---
name: data-site-access-drawing
description: The drawing of a Data table's Site access tab (workspace/data-site-access-drawing/): its boards, which step builds which line, what was not drawn; the second drawing
---

## Where is it?
- `docs/memory/workspace/data-site-access-drawing/`: the sheet `site-access.html` (seven boards, their numbered change lists, the tables "Hazır kurulumlar" and of the parts), `site-access-dark.jpg` and `site-access-light.jpg`. Labels and lists are Turkish.
- Each board is a page of its own (`today.html`, `new-closed.html`, `new-board.html`, `new-custom.html`, `new-inbox.html`, `new-phone.html`, `part-reach.html`), drawn with the product's stylesheets by relative path and `board.css`; `?theme=dark` or `?theme=light` picks the theme.
- It is the second drawing. To the first (poll 297) the owner answered: "daha iyisini yap kullanıcı deneyimini artır. gerekirse yeni modern bileşen üret." To this one: "Evet, böyle yapılsın" (`workflow/decisions-made-workspace-81.md`). The plan: `plans/data-site-access-redraw.md`.

## Which board shows what?
- 1: today's tab, for the difference (pins A to E). 2: a closed table as it first opens (lines 1 to 5).
- 3: "Notice board" chosen: the set-up, open rows, the column list, Advanced, "To use on the site" (lines 6 to 13).
- 4: set by hand with something missing: the missing lines, "Custom", the people picker (lines 14 to 18).
- 5: "Applications" chosen: the captcha, dim boxes (lines 19, 20). 6: a phone at 390 px (lines 21 to 23).
- 7: the reach scale three times enlarged (lines 24 to 28).
- The tables: each set-up's four levels; each part's markup, states and rule, what does not change.

## Which step builds which line?
- DSA1: 3, 7, 8, 16, 17, 19, 22, 24 to 28. DSA2: 1, 2, 6, 14, 15, 21. DSA3: 4, 5, 9 to 13, 18, 20, 23.

## How does a step use it?
- It opens the picture first (`Read` shows a JPEG) and builds its lines as drawn, in the drawing's words (`workflow/screen-follows-drawing.md`). Its "Screen check" ticks each number: built, or why not.
- `board.css`: "The tab's new rules" are the product's and move into `backend.src.css`; what is only for the drawing stays behind.

## What was not drawn?
- "List" and "Members' area" chosen, the open people list, the inside of the Advanced rows (unchanged), a manager who may not search the site's users (today's help line under the picker).

## Where is it once the plan has closed?
- The close-out step deletes the folder and names here the commit that still holds it (`workflow/drawing-leaves-repo.md`).

Related: docs/memory/plans/data-site-access-redraw.md, docs/memory/workspace/data-site-access-tab.md, docs/memory/workflow/drawing-is-real.md
