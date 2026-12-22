---
name: image-editor-layouts-relaid
description: Artifact Canvas layout grids laid again after a turn, in a small group or with a locked frame: layoutInner() un-turns, layoutHeld() holds Gap and Margin, layoutPicked() refuses a locked frame
module: image_editor
---

## What happens to a turned layout when a slider moves or the layout changes?
- It is laid upright in the size it had before the turn, about the same middle: `M.layoutInner()` reads frames that share one turn as they were before it.
- Before #17550 it took the turned frames' unturned boxes: a wide group turned by 90° came back as a square.
- A corner drag hands `layoutInner()` the box the person sees (4th argument), so the group follows the pointer.

## What if Gap or Margin is larger than the group has room for?
- `layoutHeld()` holds it so that every cell stays at least 2 units wide and high (`LAYOUT_LEAST`), and that value is what the frames keep; the slider that is moved gives way first.
- Before #17550 the full value was kept while a smaller one was drawn, so a small group grew when the slider came back.

## Can a layout with a locked frame be laid again?
- No: `M.layoutPicked()` answers '' while a frame is locked, so the Layout part is not shown, as the group has no corners to drag. Unlocked, it is back. Before #17550 the sliders moved the locked frame.

## How is it checked?
- `tests/image_editor_layout_hunt_test.php`.

Related: docs/memory/ui/image-editor-layouts.md, docs/memory/ui/image-editor-groups-look.md
