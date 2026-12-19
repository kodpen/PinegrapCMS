---
name: agent-canvas-attach
description: An agent's Attach to, Follow and Detach sound on a canvas (GO11): attach, detach, follow, detach_sound, the carry after every edit, attached, clip and sounds in the read
---

## What do the operations do?
- `attach` (`layer`, `to`: a layer by id or name, or `group:<gid>`): the editor's Attach to; the target's id goes into `l.att` on the follower (`ui/image-editor-attach.md`). `detach` (`layer`): Not attached, the layer lets go where it stands; a free layer is no refusal.
- `follow` (`layer`, `video`, `points`: 2 to 1800 of `{t, x, y}`): what Follow writes once its tracker has found the area (`ui/image-editor-follow.md`). `t` is the open scene's ms, rising, the first where the layer keeps its place; `x`, `y` the area's centre in the video's own pixels. The layer moves as the point moved through the video's box, turn and mirror, in linear keys thinned within a pixel; keys inside the span are replaced, size, turn and opacity kept.
- `detach_sound` (`layer`: a video): the editor's Detach sound; the clip's sound goes into `doc.sounds` with the same file, cut and place on the whole timeline, and the clip is muted (`ui/image-editor-sound.md`).

## What can the server not do?
- Follow's tracker reads video frames in the browser; the server decodes no video. The points come from the caller, so `follow` writes only the keys the stored shape holds.
- Detach sound needs no media work: the clip and the new sound read the same file.

## What happens after every edit?
- `ws_canvas_attach_keep()` (twin of `M.attachKeep()`) runs after each operation of an edit, as the editor's `change()` does: a follower left alone goes with its target's move, turn and proportional size (a text's `size` scaled with its height, as `attachFit()`); a follower moved by the same operation keeps its place; a removed target or a circle lets it go. So a `box` on a target carries its followers since GO11.
- A scene switch (`scene` choose, add, remove) carries nothing: before #14799 a copied scene's shared ids made the scene left count as a move, so opening a scene moved a follower whose target stood elsewhere there.

## What is refused?
- 422 on `operations`: `attach` for a missing `to`, the layer itself, a group it is in, a target that follows it, a gone target; `fixed` for an erased or adjusted area; `locked`; `follow` for a bad `video`, a video layer as `layer`, a hidden video, points out of shape; `follow_span` when the video does not show at the first point, the span is under 200 ms, or a point lies past the first of the video's, the layer's and the scene's end; `still` for a redaction.
- `detach_sound`: `sound` (no video or no sound track), `sound_speed` (off 1x), `sound_done` (its sound is a row already), `sound_full` (20 sounds, `ws_canvas_sound_max()`), `locked`.
- `finite` (any edit, the operation that made it named): a carry on stored geometry near the float limit (x and w of 1.7e308) gives INF, which no JSON holds; the editor would save it as null. Before #16754 the edit route threw a PHP Error (500). A Follow on such a video ends finite, as `keyList()` cleans each value.
- A sound from another site's address is dropped as `M.soundList()` drops it; the origin is `URL_SCHEME . HOSTNAME_SETTING`.

## What does a read give?
- A layer's `attached` (a layer id or `group:<gid>`, null when none) and a video's `clip` (`start`, `from`, `to`, `speed`, `sound`, `muted`; null for another layer); `sounds` (`id`, `name`, `start`, `from`, `to`, `volume`, `muted`).

## Where is it?
- `includes/workspace/canvas_keys.php`, the module GO10 began (`ws_canvas_motion_ops()`, `ws_canvas_motion_op()`); routes and tools: `api/workspace-canvas-motion-route.md`.
- Built in #14648. Tests: `tests/workspace_agent_canvas_attach_test.php`, with the same steps run through `pg_image_editor_model.js` in Node.
