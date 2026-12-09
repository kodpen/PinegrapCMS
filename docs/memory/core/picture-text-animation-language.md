---
name: picture-text-animation-language
description: An animation's language document over its scenes (PA2, #14693): words by node id, a repeat by its text, each scene fitted alone, size keys, typed letters, corrections
module: picture_translation
---

## How are an animation's words put back?
- `M.languageDoc(doc, texts, code, motion)` / `pg_picture_tr_language_doc($doc, $texts, $code, $motion)` (`includes/fn/picture_server_draw.php`) with `motion` true read the scenes the animation plays (`languageScenes()` / `pg_picture_tr_language_scenes()`, the rule of `pg_picture_tr_anim_scenes()`): the open scene in `doc.layers`, listed once; a closed one in its `doc.scenes` entry's `layers`.
- Each layer takes the text of its node id (`M.languageNodeId()` / `pg_picture_tr_anim_node_id()`: `<scene>:<layer>`, the layer id alone with no scenes, `:` and a sha1 past 64 bytes; the editor's own `sha1Hex()`), so one layer id in two scenes gets each scene's words.
- A layer with no node of its own (its word a repeat, kept at its first node by `pg_picture_tr_anim_words()`) takes the translation of the same normalized text (`languageWord()` / `pg_picture_tr_language_word()`, `pg_tr_normalize()` rules). A hidden layer takes none.
- The answer adds `motion` and `scenes`: `{ id, key, source, corrected }` per scene, `key` null for `doc.layers`, else the index in `doc.scenes`; `source` and `corrected` of the open scene are the answer's own too.
- Without `motion` (every caller of a still) nothing changed: a canvas with scenes saved as a still is read by layer id in `doc.layers` alone.

## How is it fitted in motion?
- `M.languageFitted()` / `pg_picture_tr_language_fitted()` fit scene by scene (`languageFitLayers()` / `pg_picture_tr_language_fit_layers()`): rooms read in that scene's layers alone, at rest; grow, wrap, shrink and corrections as a still's (`picture-text-fit-room.md`, `picture-text-fit-wrap.md`).
- A text with size keys is fitted at its largest key (`languageKeyScale()` / `pg_picture_tr_language_key_scale()`: the largest numeric `anim.keys` `scale`, at most 10, never under 1): the room's width and height are divided by it, never below the source's box.
- The motion is kept as it is: `anim` untouched. Typed letters (`type`) keep their `ms`, and `M.motionAt()` counts the new text's letters, so a longer text types faster; a wrapped text keeps its kind and timing.
- A text past its floor in any scene marks the copy (`fit` 1, "Look by hand"), as a still's.

## How are corrections read?
- Per layer, in every scene, as in a still (`picture-text-fit-correct.md`). A text is corrected on the canvas the animation was made from; the animation gets it when it is saved again.

## Where is it tested?
- `tests/picture_language_scenes_test.php` on `tests/fixtures/picture_language/scenes.json` (10 cases: two scenes, a repeat, a size key and the same text without, typed letters, a wrap keeping its motion, a correction in a closed scene, the mark, a long node id, one scene), PHP and Node; the reader's node ids put back; a still unchanged; the key scale.

## What uses it?
- The copy made in the Artifact Canvas passes `motion` true (`drawAnimationLanguage()`, `picture-text-animation-copy.md`).
