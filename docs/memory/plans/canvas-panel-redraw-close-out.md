---
name: canvas-panel-redraw-close-out
description: Plan canvas-panel-redraw, what CP6 takes from the steps' notes (architect, 2026-12-18): the slider label wraps, the opener buttons, shared helpers to the core, two frame faults
---

## What does CP6 do besides its line?
- The slider row's label wraps onto a second line instead of ending in an ellipsis. The 78 px label column stays, so the tracks of a panel stay in line; the tooltip stays (#16262 named Köşe yuvarlaklığı, Yatay bozulma, Dikey bozulma, Katman opaklığı).
- The opener buttons of Picture from Files, Icons and Emoji (`pgie-stkopen`) become CP3's row button (`.pgie-rowbtn`, #16260).
- `wordRow()`, `iconTile()` and `slide()` move from Draw's file to the core's parts.
- Two faults of the canvas's frame that #16231 named: at 834 px the top bar's size label runs under the Undo and Redo buttons; the rail's labels "Fotoğraf" and "Animasyon" touch the rail's edges.
- The row button takes its ground: `--pgie-field`, `--pgie-field-h` on hover. The drawing's two rules clash (`.pgie .pgie-rowbtn { background: none }` beats the rule with the ground), so the steps drew it bare; its padding and corners were drawn for a ground, and without one its text sits 10 px inside the panel's line (#16260 named it).
- The Image panel's own part, a button and a note, is turned; its frames and file list were turned in CP4 (#16259 left it).
- `.pgie-fold` is defined once, in the Panel controls; CP2 and CP3 each defined it.

## What stays as the steps left it?
- Weight in the Text panel is the editor's select in a slider row's place: five or more choices are a select (`plans/canvas-panel-redraw-screens.md`), and in the row its label lines up with the rows around it. `ui/image-editor-panel-parts.md` says so.

## What is not CP6's?
- The three look faults #16247 named (the rail cutting "Katmanlar" at 390 px, the drop frame over the rail's labels, the error notice over the scenes bar): the drop plan's close-out takes them.

## How is it checked?
- In Turkish, at 1280 px and a phone's width, both themes: the four labels above read whole on two lines; the top bar at 834 px.
