---
name: image-editor-drawing-3d-hand
description: A 3D drawing changed by hand on the Artifact Canvas: Thing, Colors, Turn, Room for words, Scene and Reset of its panel; the field change, when a draft is ordered, what a refusal does
module: drawing_3d_hand
---

## Where are the controls?
- `assets/js/pg_image_editor_drawing3dhand.js` (editor part `drawing3dhand`, bundled after `drawing3d`) and `includes/fn/drawing_3d_hand.php`. They follow the part "3D drawing" in Select's panel of one chosen drawing, only while 3D is offered.
- "Light" and "Day" are the theme's and the calendar's words in the language files, so the panel says "Lighting" and "Daylight".
- "Thing" (more than one thing; a click on a thing in the drawing chooses it: `M.drawing3dThingAt()`), "Colors" (six places at most, the largest first), "Turn", "Tilt", "Lean", "Room for words" (a thing with `bars`), the switch "Turning object" (`image-editor-drawing-3d-turning.md`), the fold "Scene" (Ground, Lighting, From above), Reset in the foot bar.
- Names, places and bars of the things come from the kept catalogue: action `drawing3d_about`, asked once a thing for each open editor.

## What does a touch do?
- It is an ordinary `change()`: the field gets `change`, the JSON text of what differs from `scene` (`M.drawing3dTouch()`). The pixels are still the old ones. So undo, redo, a save and a second page need nothing of their own.
- `change` holds a thing's whole `colors`, `turn` and the whole `camera`; a value back at what is drawn leaves it, and an empty one goes.
- A new thing of the panel needs its script in `includes/asset_lists/js/pg_image_editor.txt`; the list of parts alone does not bundle it.
- 600 ms after the last touch every awaited recipe is ordered as a draft (`drawing3dAsk()`, before the layers are drawn). A draft is known by its recipe and its change, not by its layer: copies share one, and an older one never lands.
- Drawn, it takes the layer's place without an undo step of its own, words laid on the things with it. An undo to a touch never drawn asks for it.
- A draft no layer waits for any more is stopped (action `drawing3d_stop`, only while it runs).
- The full size is not ordered while a `change` waits; a save orders the draft at once and waits for both.

## What happens when nothing is drawn?
- Refused: `change` goes, so the controls show what is drawn; the sentence stands in the part "3D drawing".
- The day used up, nobody drawing: `change` stays and is ordered when the wait is over; the controls are disabled under the reason, Reset and undo work.
- Failed: `change` stays, "Draw again".

## What reads "Set by the assistant"?
- What a control cannot show: a colour, ground or light that is no plain value of it, an angle past the slider, a thing built of shapes. The first touch replaces it (a thing built of shapes has no colour control).

## What does Reset bring back?
- The recipe and picture the drawing had when its panel opened (chosen, or the phone's sheet opened), one undo step; nothing is drawn. A save in between does not move it.

## What must a panel redraw not do?
- A draft may land while a slider is held or a code is typed: `drawing3dShow()` then redraws the stage and the part "3D drawing" alone, the controls once they are let go.
- Tests: `tests/drawing_3d_hand_test.php`.

Related: docs/memory/ui/image-editor-drawing-3d.md, docs/memory/ui/image-editor-drawing-3d-words.md, docs/memory/platform/drawing-3d-client.md
