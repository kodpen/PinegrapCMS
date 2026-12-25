---
name: image-editor-key-press
description: Artifact Canvas Animate: which layer a press takes while the playhead stands between keys: Select's hit test with the moment's values, clipping masks where they stand then, the reach by pointer
module: image_editor
---

## Which layer does a press take between two keys?
- The one drawn there at that moment. `keyHit()` calls `pressHit()`, the hit test Select's press uses at rest, with a moment `{ t, end, still }`; there is no second geometry. At rest no moment is given and nothing differs.
- `M.hitLayer()` with a moment takes the press back through each layer's move, turn and scale then (`M.groupMotionAt()`, `M.restPoint()`) and tests the layer at rest; slack and reach stay screen lengths.
- A clipping mask cuts where it stands then (`M.clipShows()` over `M.clipMotionAt()`): moved by its group, its own keys or Attach to, turned, scaled, one inside another. The mask itself is never taken. As at rest it is tested on its box, not its outline (a star's empty corner still takes the picture).
- Hidden, locked and wholly faded layers, an erased or adjusted area and a redaction (`STILL`) leave the press to what lies under them.
- Record (`recDown()`) and Animate's click that keeps the playhead (`motionDown()`) read `keyHit()` too, so also with the playhead at 0.

## How near must the press be?
- A picture or a text: a mouse or a pen 4 px inside its box, a finger to its edge, a selected layer 22 px beyond for a finger; a box handle 10 px inside.
- A line, shape or path has its own test: within 4 px of what it draws, as at rest; one without a fill is taken inside its line only where nothing else lies.

## What was the symptom?
- PR #20399: between keys a press on a clipping group took the mask, or the picture where the mask hides it, and the layer seen there could not be picked; an adjusted area took the press of every layer under it, and a line thinner than 8 px could not be taken with a mouse.

## What is left as it was?
- A press on an empty spot drops the playhead and picks at rest (`image-editor-select.md`); a double click (`editLayer()`) and the context menu's press outside Animate read the layers at rest.

## How is it checked?
- `tests/image_editor_key_press_test.php` (Node).
