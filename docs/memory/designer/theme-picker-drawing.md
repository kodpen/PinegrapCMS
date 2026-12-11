---
name: theme-picker-drawing
description: The drawing of the theme picker the owner answered on 2026-12-06 (theme-picker-drawing/picker.html): its three boards, what each shows, how it is rendered and rebuilt
---

## What is it?
- `designer/theme-picker-drawing/picker.html` (removed once built; in git at `592ad1f18a`), one sheet of three boards on the look sheet's kit (`ui/look-sheet/sheet.css`, `boards.css`). Owner (2026-12-06, agent channel poll 57, message 816): "Çizildiği gibi" (`workflow/decisions-made-product-177.md`). What was built: [[theme-picker]].
- English; `?lang=tr` writes the Turkish the owner was shown, `?theme=dark` the dark sheet, `?board=today|picker|places` one board. Renders: `picker-light.jpg`, `picker-dark.jpg`.
- Every small page and swatch is drawn from the real catalogue (`pg_design_looks()`, `pg_design_palettes()`), read on 2026-12-06: a look or palette changed later is not redrawn here.

## What does board 1 show?
- "Today, for the difference": the three pickers as they stood (`today-install.jpg`, `today-new.jpg`, `today-pane-1.jpg`), with what a person met on each. They are records of 2026-12-06, not a model.

## What does board 2 show?
- The picker at 1,040 px, for the Restaurant template.
- Head: a tile, "Theme", the worn pair's name ("Terracotta · Elegant"), and the segmented switch "Light | Dark".
- "Made for this template" (stars icon): six cards, three a row; the worn one with the ring and the tick.
- "Other ready themes" with the link "Show all 12": six smaller cards in one row.
- The fold "Choose the look and the colours one by one", open on the board. "Look": family chips with counts, the look cards with a large "Aa", the dashed tile "Make your own look", one line of description for the chosen look. "Colour palette": tone chips with counts, a search box, the palette cards (a strip of four colours, the name), the dashed tile "Your own colours".
- A card's small page: a menu line, a heading in the look's type, two text lines, a filled and an outlined button in the look's corner, a card in the look's corner, line and shadow with an accent square.

## What does board 3 show?
- The installer's Design step: the home page picture, beside it "Theme" with four cards, two a row, and the quiet button "All themes".
- The New design window's Template tab: one row (three dots of the pair, "Theme", "each template in its own", the quiet button "Change") above the template cards.
- The designer: the canvas, a "Theme" button in the top bar, and the drawer at the right with the cards two a row and the foot "Undo" (ghost) and "Done" (filled).

## What on the sheet is not to be copied?
- The counts leave "Bootstrap" (no palette) out: the chips read 34 and 11 on the sheet, 35 and 12 built ([[theme-picker-data]]).
- The frames of board 3 are sketches of where the part sits, not of the screens around it; those keep their own look.
- The sheet's own styles are the kit's: a built part copies the Design examples screen (`ui/look-design-examples.md`), "Choice cards" and the segmented control first.

## How is it rebuilt?
- By hand in the file. It was generated once from the catalogue by a script that is not kept; the lists it used are in [[theme-picker-data]].
- A render: any headless browser at 1,640 px wide, full page.
