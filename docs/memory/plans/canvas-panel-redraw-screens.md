---
name: canvas-panel-redraw-screens
description: Plan canvas-panel-redraw, the parts in words: tab line, mode bar, part head, tile, icon row, slider row, number field, ruler, foot bar; how a panel that was not drawn is turned
---

## What are the parts? (CP1; board 7 and the sheet's table)
- Tab line (`div.pgie-tabline[role=tablist]`, a tool's own tabs add `.pgie-subtabs`): 44 px (36), no box; the chosen tab has a 2 px accent line under it.
- Mode bar (`div.pgie-modebar[role=group]`): one row, 36 px. The open mode shows its icon and name and takes the width left; the others are icons with their name in the tooltip and for a screen reader. More than five modes scroll sideways; the bar never wraps. The panel's title row goes; its Reset moves to the foot bar or the part head.
- Part (`div.pgie-part`, head `div.pgie-part-head`): a hairline above, 14 x 16 px inside; the head is the label in 12 px and, on its right, the part's chosen value or one small action.
- Tile (`button.pgie-ratio` in `div.pgie-ratios`, four or three columns): 58 px high, radius 10, ground `--pgie-field`; it draws the option's own shape; the chosen tile has a 1.5 px accent line.
- Icon row (`div.pgie-iconrow[role=group]`): joined buttons with a hairline between them; a button that is on has the accent ground. Each has `aria-label` and a tooltip.
- Slider row (`div.pgie-slide`): label, the `input[type=range]`, a number field, on one line. Track 4 px, knob 14 px; the fill starts at 0 (to the right above it, to the left below it) and a plus-and-minus range marks 0 with a notch. The value can be typed; a double click on the slider sets 0; focus draws a 5 px halo round the knob.
- Number field (`label.pgie-num`): 32 px (28 beside a slider), radius 8, no frame, ground `--pgie-field`; its letter and unit stand inside. Typed; the arrow keys step by one, with Shift by ten; dragging the letter changes the value. Focus draws a 2 px accent line.
- Ruler (`div.pgie-ruler`): 36 px; a tick every 2 degrees, a long one every 10; the needle stands in the middle and the ruler slides under it; the ends fade. The arrow keys move it as the slider it replaces did.
- Foot bar (`div.pgie-bar`): stuck to the panel's foot in a tool that is applied; Reset quiet on the left, Cancel filled and Apply as the main button on the right.

## How is a panel that was not drawn turned? (CP2, CP4, CP5)
- Its controls keep their order and what they do; each becomes the part of its kind:
  - options that are shapes or pictures (kinds, line ends, frames): tiles;
  - options that are icons, and on-off buttons: an icon row;
  - a choice among two to four short words (Thin, Medium, Thick): an icon row with the words in place of icons, equal widths; five or more become the editor's select;
  - every range input: a slider row; every number input: a number field with its letter and unit;
  - a tool's own tabs: the tab line with `.pgie-subtabs`;
  - a heading: a part head, the chosen value on its right where one fits;
  - buttons that apply or cancel the tool: the foot bar; an action that cannot be undone: one row with its warning beside it (line 19).
- A list (layers, scenes, tracks) keeps its rows; only the controls inside a row change.
- The phone's sheet keeps its place and height; the parts are the same, a tile row may scroll sideways.

## What does a step check on the screen?
- No grey box round tabs or options is left in its panels; no row wraps at 304 px; no browser range or framed number box remains.
- Keys: Tab reaches every control in the old order; arrows work on sliders, tiles and icon rows; the foot bar's Apply is the tool's Enter.
- Both themes; the phone's width; a long panel scrolled to its end with the foot bar still in place.

Related: docs/memory/plans/canvas-panel-redraw.md, docs/memory/ui/image-editor-panel-drawing.md
