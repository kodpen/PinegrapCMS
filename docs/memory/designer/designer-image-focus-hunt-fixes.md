---
name: designer-image-focus-hunt-fixes
description: Image focus since the designer-image-focus hunt: one frame never hides a screen's own value, one "Set focus" layer per start, the frame follows a scroll, a press beats pending keys
module: image_focus
---

## When does the Focus control show one frame "Every screen"?
- Only when every screen has the same shape and the same point and no screen has its own value: `PGImageFocus.sizes()` checks `frames[s].own`.
- Symptom fixed (PR #12457): a phone's own value at the desktop's point (an arrow there and back) drew one frame while the head showed the "Phone" chip and the foot "This focus is the phone's own".

## What does a second "Set focus" do while the first still loads the picture?
- Only the latest start opens (a start counter in `mode()` of `style_designer_focus.js`); an open mode is ended before the new one draws.
- Symptom fixed (PR #12457): a background picture's size is always loaded again, so two quick starts drew two layers; the first was no longer `active`, so nothing removed it and its key listeners on the designer swallowed every key until a reload.
- Test: `test_image_focus_mode_second_start_opens_once` runs the part in Node over a small fake document.

## What happens when the canvas scrolls under "Set focus"?
- The mode listens to `scroll` on the canvas document (capture) and measures the frame again on the next animation frame, as on a resize.
- Symptom fixed (PR #12457): Page Down, Space, End or the scroll bar moved the page under the fixed layer, and the frame and the dimmed picture stayed where the element had been.

## What does a press on the Focus control do while the arrow keys' write waits?
- The press drops the keys' pending write (300 ms timer) and writes its own point.
- Symptom fixed (PR #12457): the keys' write landed after the press and put their point back.

Related: docs/memory/designer/image-focus-control.md, docs/memory/designer/image-focus-mode.md, docs/memory/designer/designer-focus-shape-layers-fixes.md
