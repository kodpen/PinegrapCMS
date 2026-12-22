---
name: image-editor-vector-hunt
description: The bug hunt of the Artifact Canvas's pen and vector paths (2026-12-21): what a finger, a second finger, Enter, an undo and the scissors did wrong, what was fixed, what read clean
module: image_editor
---

## What did the hunt fix?
- A double tap ending a path left a short hook: its second tap (up to 30 px from the first, the core's `onTap()`) placed a point the 4 px mouse slack did not drop. `finishPath(closed, draft, slack)` now drops one last point within 30 px for a finger (#17426).
- A second finger while drawing (pan or pinch) kept the point the first finger had just placed: the core ends the press with the second finger's `pointerdown`, and `vectorUp()` now takes that point back (#17426).
- Enter on a focused panel button (Cancel, Finish, Smooth, Sharp) finished the path or ended the editing instead of pressing it: `vectorKey()` now leaves Enter to an element `M.ownsKey()` names (#17426).
- A finger took the mouse's reach on the first point, the path under Edit points and a double tap: now `M.touchReach()` (`image-editor-touch.md`) (#17426).
- An undo under Edit points that turned the path back into a shape kept the editing: Delete did nothing. `editedKnot()` ends the editing and an out-of-range chosen point (#17426).
- Scissors on a path with `subs` gave every piece a copy of the other contours (`image-editor-scissors.md`) (#17426).

## What read clean?
- Drag of new points' handles, moving points and handles (Alt breaks), splitting a segment, Delete keeping two points and opening under three, Smooth and Sharp on one or all points, Closed, Convert to path, a mirrored path's handles, switching tools while drawing, the scissors' click and line reach.

## Tests?
- `tests/image_editor_vector_pen_test.php` runs the editor's core and tool parts under Node with a bare editor (presses, taps, keys); `image_editor_vector_test.php` the model's path maths.
