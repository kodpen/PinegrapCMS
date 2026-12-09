---
name: picture-text-animation-steps-store
description: Plan picture-text-animation, steps PA1 and PA2: words off the artboard left out, an animation's words read over its scenes, its save kept in the document, a language's document and fit over scenes
---

## PA1 (M): the store's rules, no row yet
- `pg_picture_tr_doc_words()` (`includes/fn/picture_translation.php`) leaves out a text or sticker layer wholly off the artboard: a pure test on the layer's place, size and turn. A document with no artboard (a photo) keeps every layer; a layer partly on the artboard counts.
- A still's counts lose such a text at its next save or extraction; its drawn rows change only when its counted words change.
- A new pure reader of an animation's document: the scenes in play order (the open scene from `doc.layers`, a closed one from its entry's `layers`, `ui/image-editor-scenes.md`), the same layer tests, a layer counted when on the artboard at rest or at one of its keys (`anim.keys`), a node id that stays unique across scenes within 64 characters, one word once.
- The animation's document keeps its save: `animation.save` holds the Save animation dialog's size, rate, quality, repeat and sound choices, numbers and known names only, checked by `pg_image_edit_validate()`. An animation saved before this has none: it gets no copy until it is saved again, and its row says so.
- `pg_picture_tr_live_doc()` answers kind `animation` for a file whose newest version names one; the prune's reasons and `pg_picture_tr_forget()` know the kind.
- The store is not written for an animation yet: PA3 turns it on with the first drawer, so no row waits with nothing to make it.
- Tests, red first, in `tests/picture_translation_test.php`: off the artboard, partly on, turned, no artboard; two scenes, a closed scene, a key that brings a layer in, a layer id repeated in two scenes, one word in two scenes; the validator's refusals of `animation.save`.

## PA2 (M): a language's document over scenes
- `M.languageDoc()` and `M.languageFitted()` with their twins `pg_picture_tr_language_doc()` and `pg_picture_tr_language_fitted()` take every played scene: each scene's words put and fitted in its own layers. `tests/fixtures/picture_language/` gets a scenes case run by both sides; a change to one side changes the other.
- The fit in motion: the room is measured at rest; a text with size keys is fitted at its largest key; typed letters keep their span, so a longer text types faster; a wrapped text keeps its motion. A text past its floor marks the copy "Look by hand", as a still's.
- `corrections` are read per layer as in a still (`core/picture-text-fit-correct.md`). A text is corrected by hand on the canvas the animation was made from and reaches the animation when it is saved again.
- No screen changes. Tests under Node and PHP on the shared fixtures: two scenes, a size key, typed letters, a correction in a closed scene.

## What do both steps leave alone?
- Every screen, the page pass, the queue, the server's job.
- A Workspace canvas: its callers keep `$words` false.
