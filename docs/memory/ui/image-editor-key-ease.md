---
name: image-editor-key-ease
description: Artifact Canvas keyframes: a key without an ease is linear (M.KEY_EASE), what older keys stored, the curve an eased span shows on the lane, a picked group's selection box at the playhead
module: image_editor
---

## Why did a layer rest at every keyframe?
- Until #20226 a key set by hand or by an agent got the ease "in-out" (Gentle): on a path through several keys the layer slowed to a stop at each, for seconds on a long span, and nothing on the lane said so.
- Now a key that names no ease is linear, as a recorded move's keys are: half the time is half the way. One default, read by all: `M.KEY_EASE` in the model (`keyRest()`, `keyList()`, `keySet()`), `pg_picture_motion_lists()['key_ease']` in the server's twin, which `ws_canvas_key_ease()` reads for an agent's keys. `tests/image_editor_keyframes_test.php` holds them equal.

## What does a canvas saved before play?
- As it did. The old default was written into every key (`M.keySet()` ends in `M.keyList()`, which fills `ease`), so such keys store "in-out" and nothing tells them from a chosen ease. No saved document is rewritten: "Easing of every keyframe" on the Path tab (`keysEaseAll()`, from two keys on, a layer's or a picked group's, also on a phone) set to Linear makes the whole path even in one undo step; "Easing into this keyframe" sets one span.

## What does not read this default?
- In, Loop and Out (`newMotion()` picks theirs), a recorded move and Follow (they write "linear" themselves), a scene's transition and a clip's transition (always in-out). Attach to has no ease of its own: it carries its target's motion.

## How is an eased span seen?
- `M.keyEases(keys)`: the spans whose later key has another ease than linear. Each shows its ease's own curve on the lane behind the diamonds (`.pgie-trease`, `drawEases()`), redrawn while a diamond is dragged; the diamond it ends at names the ease in its tooltip and to a screen reader. On a phone there are no lanes: the Path tab names it.

## Where is a picked group's box while the group moves?
- Round its layers where they show then, with their size and turn (`M.groupBoxAt()`, `keyGroupBox()`), its handles away; at rest it is the group's box again. Before #20226 it stayed at the rest place with its handles, beside the layers' boxes that followed.
- The selection bar over the object goes with the boxes as the playhead is moved.
