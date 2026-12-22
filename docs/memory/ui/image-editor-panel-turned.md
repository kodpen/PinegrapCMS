---
name: image-editor-panel-turned
description: Artifact Canvas panels turned with the panel's parts in CP5 (#16259): Canvas, Resize, Export, Animate, keys, record, scenes, sound, clip, layers list, phone sheet; the kit's variants it added
module: image_editor
---

## Which panels are built of parts?
- Plan `canvas-panel-redraw` CP5 (#16259): the Canvas panel (size as two number fields, anchor grid on the field ground, presets as tiles drawing their shape, the chosen one named in the head), Resize inside the size's part, Export (format and longest side as `choice()`, quality as a slider row, Save with these settings in a foot bar), the layers list (a part "Layers", Select all its head's action).
- Animate: the layer's name as a part head, In / Loop / Out / Path as a tab line (`.pgie-subtabs`, a set phase keeps its dot `.pgie-mhas`), kinds as tiles of an icon (`X.iconTile()`, the bar's Motion popover shares them), direction as an icon row, delay and duration as time slider rows, ease, repeat and the picture's move as `choice()`.
- Path tab: Attach to, Record (its speed a word row, Follow's note after Record's), the key list as `choice()`, the key's fields as slider rows; Remove and Clear stay last. Scenes, the sound and the clip panels the same way; Split, Duplicate, Delete, Detach, Replace as icon rows.
- The Image panel after CP6: `image-editor-panel-use.md`. Not turned: the tracks and the play bar (the stage's dock, a timeline, not a setting).

## What did the kit gain?
- `choice(label, items, value, pick, off)`: two to four words of nine letters or fewer as an icon row of words, else the editor's select.
- `iconRow()` items take `off` (disabled, 0.38), `title` (a tooltip other than the name) and no `icon` (the name shown, a word row). Icons with their words (a path's Smooth, Sharp, Closed) add a `<span>` a button: there every item needs an icon, else its word is printed twice (Closed, until 2026-12-22). `tabLine()` tabs take `cls`.
- `slideRow()` takes `unit` and `off`; `numField()` takes `off`. A long slider name wraps in its column (`image-editor-panel-use.md`); CP5's name above the track (`M.slideHeaded()`, `.pgie-headed`) went in CP6 (#16291).
- `X.timeRow()` (motion part): a slider row in seconds kept in ms, unit `motionSecondsUnit`; `M.numParse()` reads past a short unit word (s, sn).

## What does the phone sheet keep?
- Its place and height. In a body of parts the play bar and the scene strip keep 12 px from the sides, the clip's rows 16 px (`.pgie-pb.pgie-parts > .pgie-mbar` and the rules after it).

## How do long words fit the 304 px panel?
- Foot bar: the spacer brings no gap and Reset starts 8 px earlier; three words still too long (German) take a second row, the buttons at the right.
- Mode bar: the closed tabs shrink to 28 px first, then the open one's word ends in an ellipsis (its full name is the button's title); no tab leaves the panel.
- Canvas: "Fit to content" and "Fit to selection" (`.pgie-boardfits`) take a second line.
- Symptom: in Spanish and German Apply and "Fit to content" ran past the panel's edge.

Related: docs/memory/ui/image-editor-panel-parts.md, docs/memory/ui/image-editor-panel-use.md
