---
name: printed-empty-last-sheet
description: An empty sheet at the end of a printed page (Ctrl+P, PDF) - what makes it on panel screens, the Queue desk and the shared board, the rules that take it away, how to find one
---

## What makes an empty last sheet?
- Room kept under the last card when that card ends close to the foot of a sheet. A margin at a sheet's foot is dropped in a block, but kept at the end of a flex or grid box and carried over; padding is always carried over.
- An unseen box after the content counts too: the two hidden lines a screen reader hears (`#pg_live_polite`, `#pg_live_assertive`) are 1 px high.

## Which rules take it away?
- Panel screens (Queue desk, #23407): the print block of `backend.src.css` makes `.software-content` a block and does not print the two hidden lines. The screen is a flex column, which kept the 1rem margin of the "Waiting" card. Neither of the two rules helps alone.
- The shared page of a task board (#23407): the print block of `workspace_guest.css` takes off the padding under the column, the row of columns and the page (`.pg-guest-shared`, a shared note, too).
- There a gap between two cards that falls on a sheet's edge is not drawn, yet the grid row counts it: the column has `margin-bottom: -.5rem`, and the row gap is 1.25rem so that two rows of columns stand as far apart as before.

## How is one found?
- It shows in a window of 6 to 20 px only: print the page with a spacer in its head grown by 1 or 2 px, at several numbers of cards, A4 and Letter, upright and across, and look for a sheet without text (`pdftotext`, a form feed ends each sheet).
- Stop the guided tour (`pg_tour.js`) first: on a first visit its words are printed on every sheet and an empty one does not look empty.

Tests: `tests/panel_print_page_test.php`. Related: docs/memory/ui/panel-printed-pages.md
