---
name: tour-ring-and-sheet
description: Where the guided tour draws its ring (kept 4px inside the screen), when the phone sheet goes to the top, and why a late step callback does nothing once the tour moved on or closed
---

## Where is the ring drawn?
- `ringBox()` in `assets/js/pg_tour.js`: the target's rectangle plus the step's padding, then kept `RING` (4px) inside the screen on every side; the ring and its halo are box-shadows outside the cut-out.
- Before, only left and top were clamped to 0 and the width kept: the bar across the top and the menu down the left had their ring outside the screen on two or three sides (390 px and 1440 px alike), and a clamped box was shifted right by its padding.
- A centred step parks the cut-out at -20px, -20px with no size: its shadow still dims the screen, and at 0, 0 a bit of the ring showed in the corner.

## Where does the bubble sit on a phone?
- Under 576px it is a sheet at the foot of the screen (`pg_tour.css`). When the cut-out's middle is in the lower half (`sheetOnTop()`), `paint()` adds `.pg-tour-sheet-top` and the sheet sits 10px from the top for that step; a centred step removes it.
- Why: the File Manager step "What you selected" rings the status bar at the foot of the screen, and the sheet covered it whole at 390px.

## What happens to a step callback that comes late?
- `visit` is raised on every `goTo()` landing and in `finish()`. `reveal()` (painted 300ms after a step's scroll) and the callback of a step's `before()` return when the tour is not running or the number changed.
- Why: Escape within 300ms of Next closed the tour, then the late `reveal()` painted it and focused the hidden Next: focus ended on the page body instead of the My Menu toggle `focusBack()` had given it. A `before()` (the menu drawer step, 360ms) calling back after Escape or another Next showed its step again the same way.

## What checks it?
- `tests/tour_engine_test.php`: `…_ring_stays_inside_the_screen`, `…_phone_sheet_moves_up_over_a_low_control` (both run the functions in Node), `…_late_step_callbacks_do_nothing_after_the_tour_moved_on`.

Related: docs/memory/ui/guided-tour.md, docs/memory/ui/explorer-tour-texts.md
