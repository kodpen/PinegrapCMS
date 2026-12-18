---
name: tour-auto-start-first-click
description: A guided tour opens on its own only while nobody has clicked or typed on the page and no dialog is open: the touched flag in pg_tour.js, why (#12594), and the explorer tour's start without a pause
---

## When does a tour open on its own?
- `PgTour.autoStart()` runs the first unwatched tour only while the page is untouched: `noteTouch()` (capture-phase `pointerdown` and `keydown` on `document`, a modifier key alone not counted, nothing counted while a tour runs) sets `touched`, and `beginFirstUnseen()` returns on it, at every 150 ms wait for `ready()` too.
- A tour held back this way is not remembered (`remember()` runs only in `finish()`), so it opens on a later visit; Watch the tour and the Interface tour row (`PgTour.start()`) play it whatever was pressed.
- A tour watched to the end clears `touched` before the next one in the queue is asked for (900 ms later): the presses on Next were on the tour.

## Why?
- Issue #12594: on dev the File and Catalog Manager tours opened about five seconds after the screen was drawn, once the listing and then the tree had arrived over the network (`ready()` = `tourContentReady`, the two requests run one after the other). A click on a toolbar button in those seconds opened its menu, then the tour's veil came over it, so the screen changed under the person; a click just as it opened landed on the veil.
- Starting the tour before the content would ring empty boxes and leave the right-click steps with nothing to open, so the tour still waits for the content and gives way to a person already at work.

## What if a dialog is open?
- `beginFirstUnseen()` waits while `dialogOpen()` finds a `dialog[open]:not(.hiding)` (a Bootstrap 6 dialog or drawer), like a `ready()` that is not yet true (150 ms polls, given up at 4 s). Closing the dialog is a click or a key, so the tour then waits for a later visit (`touched`).
- Why: on the first dashboard visit "What is this site for?" (`#pg_dash_launch_purpose`) is open when the frame tour's `autoStart(700)` fires. A Bootstrap 6 dialog is in the top layer and makes the page inert: the tour ran unseen behind it, took the Escape meant for the dialog (the dialog stayed open) and was written down as watched. Interface tour and Watch the tour (`start()`) are not held back.

## When does the explorer tour start?
- At once when the content is in: `PgTour.autoStart(0)` in `view_folders.php` (was the 400 ms default). The frame tour's own `autoStart(700)` from the header is unchanged.

## What checks it?
- `tests/tour_engine_test.php` (`test_tour_engine_auto_start_yields_to_a_first_click`, `…_waits_out_an_open_dialog`), `tests/folder_tour_texts_test.php` (`…tour_starts_without_a_pause`).
- On a sandbox with the screen's `api.php` requests held 4 s: a click on New at 1 s opens the menu and no tour follows; with no click the tour opens at about 8.7 s. The engine before the fix put the tour over the open menu.

Related: docs/memory/ui/guided-tour.md, docs/memory/ui/explorer-tour-texts.md
