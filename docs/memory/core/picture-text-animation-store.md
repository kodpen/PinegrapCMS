---
name: picture-text-animation-store
description: Animations' picture text store rules (PA1, #14677): off-artboard words left out, words over scenes and their node ids, animation.save, kind animation
module: picture_translation
---

## Which words of a still are counted?
- `pg_picture_tr_doc_words()` leaves out a text or sticker layer wholly off the artboard (`pg_picture_tr_layer_on_board()`): its box (x, y, w, h) turned by `rot` around its centre, tested against 0..width, 0..height. A box that only touches an edge is off; partly on counts.
- No artboard (a photo) keeps every layer; a layer with no numeric box counts. A still is read at rest: its keys are not read.
- Owner (2026-12-09, decisions part 195): only words a visitor sees are counted, on cost. A still loses such a text at its next save or extraction; row states move as before.

## How are an animation's words read?
- `pg_picture_tr_anim_words($doc)`, pure, rows as a still's. Scenes in play order (`pg_picture_tr_anim_scenes()`): the open scene's layers are `doc.layers`, a closed one's its entry's `layers`. Scenes count only with two or more and `doc.scene` among them, as `M.canvasOpenDoc()` opens a canvas; else one scene of id `''`.
- A layer counts when visible and on the artboard at rest or at one of its `anim.keys` (move x, y, `scale` and `rot` added around its centre), or when a group it is in moves by keys of its own (`gfx[gid].keys`), whose path is not followed.
- One word once: a text met again, in the same scene or another, is kept only at its first node.

## Which node ids does an animation's word get?
- `pg_picture_tr_anim_node_id($scene_id, $layer_id)`: no scenes, the layer's own id (as a still); else `<scene id>:<layer id>`, e.g. `s2:l3`; a pair over 64 characters, or a scene id with a colon, `:` and the sha1 of `scene id + "\n" + layer id` (41 characters).
- A language's document over scenes puts the words back by exactly these ids (`picture-text-animation-language.md`). A layer whose text was dropped as a repeat has no node of its own: it takes the translation of the same text.

## What does animation.save hold?
- The Save animation dialog's choices, sent by Save to Files (`saveAnimationFile()`, `pg_image_editor_render.js`) in `doc.animation.save`: `edge` (longest side, whole 1-8000), `fps` (1, 10, 15, 20, 24, 25 or 30), `loop` (0 forever, else 0-65535), `dither` and `sound` (true or false). Edge and fps required; any other name refused.
- `pg_image_edit_validate()` refuses a bad one (error `animation`); `pg_image_editor_animation_doc_json()` keeps a valid one beside the server's `source`, `base`, `format`; `pg_image_editor_animation_save_of()` reads it.
- An animation saved before this has none: it gets no copy until it is saved again, and its Languages list says so (`picture-text-animation-copy.md`).

## Which kind is an animation?
- `pg_picture_tr_version_kind($row, $doc)`: `animation` when the newest row's `source` is `animation` and its document's member names GIF, APNG (`png`), WebP, MP4 or WebM; a PDF of the scenes is none. The member alone proves nothing.
- `pg_picture_tr_live_doc()` answers it, with `save` (the animation's save, or null) and `base` null.
- Its copy is made by the Languages list and the queue view (`picture-text-animation-copy.md`); a still's draw refuses it; the server's job makes a GIF, APNG or WebP one, an MP4 or WebM where the host's ffmpeg makes it (`picture-text-animation-server.md`, `picture-text-animation-video.md`).
- The prune keeps an animation that holds its newest version's bytes (`pg_picture_tr_holds_version()`, by sha1 or, in the object store, by size; a video's row has no width or height) and drops it once changed; `pg_picture_tr_forget()` deletes its languages' copies as a picture's.

## When is the store written?
- At action `animation`'s save and at the extraction, since PA3: `picture-text-animation-copy.md`.

## Where is it tested?
- `tests/picture_translation_test.php`: off the artboard, partly on, turned, no artboard; two scenes, a closed scene, a key bringing a layer in, a repeated layer id, one word in two scenes, a group's keys; the node ids; `animation.save`; the kind.
