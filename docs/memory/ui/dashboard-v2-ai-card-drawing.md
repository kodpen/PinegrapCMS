---
name: dashboard-v2-ai-card-drawing
description: The drawing of the dashboard Assistant card's redraw: one sheet of six boards in the product's own markup and stylesheets, what each board holds, how the pictures are made
---

## What is drawn?
- `ui/dashboard-v2-ai-card-drawing/`: `card.html` (the sheet, on `../look-sheet/sheet.css` and `boards.css`), `frame.html` (the card), `drawing.css` (the new rules), `card-dark.jpg`, `card-light.jpg`.
- Approved by the owner on 2027-01-01 (`workflow/decisions-made-product-500.md`); built by `plans/assistant-card-redraw.md`, steps ASC1-ASC3.
- The card on every board is the product's own: `frame.html` prints the card's markup (`includes/dashboard/v2/cards/ai.php`, `pg_dash_cards_assistant.js`) under the dashboard's ancestors and links Bootstrap, `backend.min.css` and `pg_dash.min.css` in the panel's layer order. It stands in a frame because the sheet kit's rules are unlayered and would win over every layered product rule.
- `drawing.css` holds only the rules the redraw adds, written as the "Assistant card" section of `pg_dash.src.css` writes its own (`@layer custom`, the card's root in `:where()`), every colour a `--pgd-*` token. The steps move them there.
- `frame.html?s=today`, `a`, `c` or `b` draws one state, `&t=light` the light theme, `&p=5,6` only those pins. A part carries `data-pin`; the frame's script draws the pin and tells the sheet its card's height.
- The figures and the names of records, channels and assistants on the sheet are examples.

## Which boards?
- 1 Today, for the difference (pins 1-4): Claude not connected, Pinegrap AI on, the digest off.
- 2 An assistant works (5-14): the header chip, the digest, "Sizi bekleyenler", the one writing box on "Sor", the foot.
- 3 "İş ver" (15-17): the picker's list open, an application agent chosen, the note under the box.
- 4 No assistant (18-21): the lead and the four equal tiles.
- 5 Phone, 360 px (22-25): the cards of boards 2 and 4.
- 6 Parts and rules: each part, its classes (the new ones marked), measures, tokens and step.
- Under each board its numbered list: the part, what it is today, what it becomes, the step that builds it; then what does not change. A pin's number is the same on the sheet, in the plan and in a step's "Screen check".

## What was refused first?
- A mock drawn by hand to look like the panel. Owner (2027-01-01): "gerçek panel ve modern tasarımla çiz bu bana varsayımsal çizim havası verdi". The sheet in the product's own stylesheets followed (`workflow/drawing-is-real.md`).

## How are the pictures made?
- `card.html`, then `card.html?light`, is opened in headless Chrome at device scale 1, the window as large as its `.stage` once every frame has sent its height, and saved as a JPG.
- The product's built stylesheets are read as the repo holds them, so a render shows the look of the day it is made.

## When does it go?
- With the plan's close-out step ASC4 (`workflow/drawing-leaves-repo.md`): the folder is deleted; this file stays and names the commit that still holds it.

Related: docs/memory/plans/assistant-card-redraw.md, docs/memory/ui/dashboard-v2-ai-card.md, docs/memory/workflow/decisions-made-product-500.md
