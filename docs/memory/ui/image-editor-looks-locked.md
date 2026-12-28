---
name: image-editor-looks-locked
description: A Look on an Artifact Canvas with locked layers: they keep their colours and font, what they still count for, the line that says how many were left, the one place that asks (#22808)
module: image_editor
---

## What does a Look do with a locked layer?
- Nothing: a locked layer keeps its colours, its effects and its font (architect, 2026-12-28, #22808; `workflow/decisions-made-product-450.md`). Before, a Look recoloured it like any other, a locked logo too.
- The unlocked layers are mapped as if only they were there: a locked layer's colour is not ranked and takes no place of the palette, and the heading font goes to the largest unlocked text.
- It still counts as what is seen: a locked shape over the board covers it (`lookColors()`, `lookShine()`), and an unlocked text on a locked shape is made readable against that shape's kept colour.
- A locked text can be hard to read on the look's new ground: the person sees the line, unlocks it and presses the look again.

## Where is it said?
- `M.lookLeft(doc)` counts the locked layers a Look would have changed (a text or a drawn kind; a picture never changes, so it is not counted) on the open scene.
- Looks panel and its Shuffle: a line over the stage, "1 locked layer kept its colours and font." or "{n} locked layers kept their colours and fonts."; none when there is none.
- The assistant's step: the row "Applied a look" goes on with the same count, and `change_canvas` is told that locked layers keep theirs.

## Which ways apply a Look?
- Two, and both go through `M.lookApply()`, which holds the rule: the Looks part (`applyLook()`, Shuffle too) and the assistant's step `look` (`assistApply()`, live or as an answer).
- A ready design opens in its own colours and applies no Look; its locked tint (`image-editor-starts-tint-locked.md`) therefore keeps its colour under a Look until it is unlocked. A Look works on the open scene alone; no command applies one to several scenes or canvases.

## Tests?
- `tests/image_editor_look_test.php` (`…_locked_…`).

Related: docs/memory/ui/image-editor-looks.md, docs/memory/ui/image-editor-locked-panel.md, docs/memory/ui/image-editor-assistant-looks.md
