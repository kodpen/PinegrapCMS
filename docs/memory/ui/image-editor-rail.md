---
name: image-editor-rail
description: The Artifact Canvas rail's group items Photo (Fotoğraf) and Vector (Vektör): which tools they hold, the mode switch, the mode reopened, letters and hints, M.railItems()
module: image_editor
---

## Which rail items hold several tools?
- `M.RAIL_GROUPS` in `pg_image_editor_model.js`: `photo` (Photos, Crop, Adjust, Redact, Select area, Frame) and `vectors` (Pen, Scissors, Shape builder, Warp, Free deformation), owner 2026-11-03/04 (`workflow/decisions-made-product-27.md`). A new mode joins a group by adding its tool name to the group's list.
- `M.railItems(list)` turns a call's tools into rail items `{ id, modes }`: a group stands where its first tool stands in the profile's list, its modes in the group's order; a group with one tool of the list is that tool's own item (a caller's list with Frame alone).
- Both rail profiles list `photos` second, so the rail is Select, Photo, Canvas, Draw, Text, Sticker, Vector, Animate, Layers at the foot on an opened photo and on a canvas; it keeps its labels at 1280×800. The phone's bar is the same list.
- Photo's modes: all six on an opened photo; Photos, Crop, Adjust and Frame on a canvas (owner 2026-12-18, `workflow/decisions-made-product-254.md`; PP1, Crop by PP2: `image-editor-canvas-crop.md`, Adjust by PP3: `image-editor-canvas-adjust.md`). Redact and Select area stay an opened photo's. The Photos mode's panel: `image-editor-openverse.md`.
- The mini bar (a caller's `tools`, annotate) keeps a button per tool.

## How does a group behave?
- `this.tool` stays the mode's own tool, so each mode keeps its panel, hint, letter (`M.toolKey()`) and pointer handling; only the rail button is the group's (`toolButtons[groupId]`, pressed in each of its modes).
- A press opens the mode shown last (`this.railLast`, recorded in `render()` so a letter or leaving Crop counts); the first time `M.railOpen(item, last, photo)` opens `RAIL_FIRST`'s mode on an opened photo (`photo` is `!!doc.source`: Crop), else its first (Photos on a canvas, though it holds Crop; Pen for Vector). Pressing it again while one of its modes shows toggles the sheet as any tool does.
- `modeSwitch()` draws the mode bar (`.pgie-modebar`, role group, label `railMode`; `image-editor-panel-parts.md`) at the top of the panel in place of its title row; a mode's label is `mode_<tool>` when defined (`mode_vector` is Pen), else `tool_<tool>`. A switch goes through `pickTool()`, which keeps the selection.
- The mode bar never wraps (`image-editor-panel-parts.md`): the open mode shows its icon and name, the others their icon; more than five (an opened photo's six) scroll sideways.

## How does the rail fit its labels and buttons?
- Labels are 10.5 px, set on `.pgie .pgie-tool` above the editor's button reset, which drew them at 14 px to the buttons' edges until CP6 (#16291, `image-editor-panel-use.md`).
- A one-word label (Turkish "Animasyon", "Katmanlar", "Fotoğraf") is kept on one line: `fitRailLabels()` shrinks it to fit the button, down to 8.5 px, rather than breaking inside the word; a multi-word label ("Dışa Aktar") wraps between words, and a word fitting neither breaks inside the button, never over it (#6613, #9234).
- A rail too short for all its buttons (`fitRail()`, run on a new rail and a resize, then `fitRailLabels()`) draws them closer (`.pgie-rail-tight`), then shows icons only (`.pgie-rail-icons`; titles name the tools); the rest scrolls under the Layers button, sticky at the rail's foot and at the end of a phone's bar.
- On a phone's bar the Layers button is as wide as its label ("Katmanlar" was cut at 390 px) and a 14 px fade of the bar's surface covers the tool scrolled under it, so no word is cut by its line (CD3 #16269).
- Pressed, its tint (see-through in dark mode) lies over the opaque `--pgie-surface`, or the tool under it shows through (#17730).

## Where is it tested?
- `tests/image_editor_rail_test.php`: the profiles' items and modes (a canvas's Photos, Crop, Adjust and Frame), the first mode on a photo and on a canvas, the reopened mode, the letters. The pressed Layers button's ground.
