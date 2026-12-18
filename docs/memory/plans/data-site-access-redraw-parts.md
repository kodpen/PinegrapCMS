---
name: data-site-access-redraw-parts
description: Plan data-site-access-redraw, steps DSA2 and DSA3 in words: the summary card, the six ready set-ups, what is missing, the one column list, the Advanced sub-lines, "To use on the site", the foot
---

## The summary card (DSA2, boards 2 to 5)
- `div.pg-card-inner.pg-site-sum` at the top, in place of the state line: an icon tile (`pg-icon-tile-lg`: closed `bi-lock` gray, open `bi-globe2` teal, amber while something is missing), one strong sentence, a scope line under it, a pill at the right: "Closed" (`pg-tone-gray`), "Open" (`pg-tone-teal`), "2 missing" (`pg-tone-amber`).
- The sentence is built from the four levels: "Everyone sees.", "Members add rows.", "2 people update every row." The same audience in a row joins into one sentence; closed permissions are counted last in one ("Update and delete are closed."). All closed: "No page can use this table."
- Sentence and pill turn with every choice, before any save.

## The ready set-ups (DSA2, boards 2, 3 and 5)
- Six choice cards, `div.pg-start.pg-start-choice.pg-preset[role=radiogroup]`, three across, 8 px apart: "Closed", "List", "Applications", "Members' area", "Notice board", "Custom". Their levels for View, Add, Update, Delete are the drawing's table "Hazır kurulumlar".
- A card pressed sets the four scales at once. An empty column list is filled ("Sees": every column the site may read; "Fills in": every one it may write); a filled one is left. Nothing of it is stored or posted: the chosen card is read from the four levels, and levels that fit no card choose "Custom", whose press changes nothing.
- On a phone the cards are one row that scrolls sideways (a card 148 px, scroll snap), the chosen one brought into view.

## What is missing (DSA2, board 4)
- Three cases: "People" chosen and nobody named; View open and no "Sees" box ticked; Add or Update open and no "Fills in" box ticked.
- Each is a line under the summary (`bi-exclamation-triangle`, `--pg-warning-ink`) that scrolls to its place and gives it the focus; the pill counts them. They never stop a save: the save's checks and refusals stay as they are.

## The column list (DSA3, boards 3 and 4)
- One list, `div.pg-card-inner.pg-cols`, in place of the two: a row a column (40 px) with its name and kind and two boxes, "Sees" (`site_columns[]`) and "Fills in" (`site_write[]`), in two 72 px columns (56 and 76 on a phone). The two heads are buttons that tick all of theirs, or clear them when all are ticked.
- A column with a fixed value: in place of "Fills in" a pin (`pg-icon-button-sm`, `bi-pin-angle-fill`, accent) that opens "Fixed values". A formula: a dash, tooltip "A formula is worked out, not filled in". Kinds closed to the site stay in the list, dim, with `bi-lock` and "Closed to the site"; today's footnote goes.
- Boxes are dim (45 %) and still tick while their permission is closed, with a note under the list. A head with nothing ticked while its permission is open is amber, with the cure in one press: "Tick every column the site may read" / "… may write".

## Advanced, "To use on the site", the foot (DSA3)
- The Advanced rows and their inside stay. Each row's sub-line says what is set ("1 column: Price", "5 rows a member, 50 a day"), or "Not set" / "No limit".
- "To use on the site", only while the table is open: the Data system widget shows it; a page that adds, updates or deletes is written by a developer, and it says there is no ready form.
- The foot: "Save" is shut until something changed; then "Unsaved changes" with an amber dot stands at its left (`span.pg-site-unsaved[role=status]`). Closing the drawer with changes asks first, in the words of the Workspace's "Close without saving?".

Related: docs/memory/plans/data-site-access-redraw.md, docs/memory/plans/data-site-access-redraw-grid.md, docs/memory/workspace/data-site-access-drawing.md
