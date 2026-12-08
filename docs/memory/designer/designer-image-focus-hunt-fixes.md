---
name: designer-image-focus-hunt-fixes
description: Image focus since the two focus hunts: one frame per own value, one "Set focus" layer, scroll, press over keys, a background's top left, a bracket in its address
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

## Where does a background with no position keep its wider screens?
- At the top left, where CSS draws it: `pg_focus_decls()` and `_sdFocusDecls()` fill an empty desktop with `0% 0%` for `background-position`, `50% 50%` otherwise. The host gives the part `F.none` (`[0, 0]` for a background), so the point, the frames and the foot ("Wider screens keep the top left corner") agree.
- Symptom fixed (PR #14372): a phone's own focus moved the desktop picture to the middle.

## How is a background picture's address read?
- `_sdFocusCssUrl()` in the core: a quoted address with its CSS escapes undone, else a bare one; the computed background-image first, then the style's.
- Symptom fixed (PR #14372): an address with `)` or a quote was cut, so the control showed a broken picture.

## What else changed in PR #14372?
- A refused write (read-only page, locked element) draws the canvas element again; the one "Every screen" frame follows a drag on a phone or a tablet; an Aspect Ratio such as `.75` holds on the frames.

Related: docs/memory/designer/image-focus-control.md, docs/memory/designer/image-focus-mode.md, docs/memory/designer/designer-focus-shape-layers-fixes.md
