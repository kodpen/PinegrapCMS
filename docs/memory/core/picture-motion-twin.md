---
name: picture-motion-twin
description: The server's PHP twin of the Artifact Canvas motion (#14678): presets, keyframes, a group's keys, Attach to, scenes and transitions at one moment; shared fixtures; what it does not hold
module: picture_motion
---

## What does it answer?
- `includes/fn/picture_motion.php`, pure, paints nothing: the state of every layer at a moment as the editor plays it. Loaded by `picture_server_draw.php`, not by `functions.php`.
- Twins of `pg_image_editor_model.js`: `pg_picture_motion_at()` = `M.motionAt()` (in, loop, out, an exit's own end `out.at`, the layer's keys on top), `_key_at()` = `M.keyAt()` (keys cleaned as `M.keyList()`; without an ease linear, `ui/image-editor-key-ease.md`), `_layer_at()` = `M.groupMotionAt()` (Attach to `l.att`, then a group's keys `l.gfx`, the innermost first), `_doc()`, `_base_at()`, `_scene_at()`, `_scene_view()`, `_transition_at()`.
- `pg_picture_motion_frame($doc, $t, $w, $h)`: one moment of the whole timeline as the editor's `renderFrame()` composes it over scenes: the scene, its time, each drawn layer's state (hidden left out, a redaction at rest), the base move; during a transition the scene before at its last moment and the two scenes' places (`fx`).
- Motion rules themselves: `ui/image-editor-motion.md`, `image-editor-keyframes.md`, `image-editor-attach.md`, `image-editor-groups-look.md`, `image-editor-scenes.md`.

## What does it not hold?
- `pg_picture_motion_held($doc, $clips = false)`: `video` for a video clip unless the caller reads clips' frames (`$clips`, since #14719: `picture-text-animation-clips.md`), `kind` for an in, loop or out kind not in the model's lists, `field` for an `anim` field beside `in`, `loop`, `out`, `keys`; every scene is read. '' when it holds all.
- `pg_picture_tr_server_plan(..., $frames = true)` answers error `motion` for such a document: an animation's frames are left to a browser. A still is drawn at rest and is never asked. The translation job passes `$frames` for an animation's row; its frames are painted by `pg_image_draw_film_frame()` from `pg_picture_motion_frame()` (`picture-text-animation-server.md`).

## How does it read a value the editor never writes?
- As JavaScript does (bug hunt #14798): an in or out `ease` that is not a string runs linear (PHP's loose `switch` matched `true`, and `0` on PHP 7, to `out`); a phase `kind` of `'0'` or a list is set, as JavaScript's truthiness reads it, so its span and `out.at` count and `pg_picture_motion_held()` answers `kind`.

## How are the twins kept equal?
- `tests/fixtures/picture_motion/` (ease, motion, keys, groups, frames): inputs with the browser model's answers. `tests/picture_motion_test.php` runs them through the PHP twin and through the model under Node; numbers within a millionth (sine and cosine may part in the last digit).
- A change to one side changes the other and the fixtures' answers. The Node side composes the frame from `M.sceneAt()`, `M.sceneView()`, `M.groupMotionAt()` and `M.sceneTransitionAt()` as `renderFrame()` does; a change to that composition in the editor changes the test's script too.
