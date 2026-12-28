---
name: image-editor-locked-panel
description: A locked layer in the Artifact Canvas's side panel: the lock guards its look, controls off with a line and Unlock, several layers of which some are locked, the one place that asks (#22507)
module: image_editor
---

## What does the panel do with a locked layer?
- The lock guards the look as well as the place, against a Look of the Canvas tool too (`image-editor-looks-locked.md`). A selected locked layer: its controls are off, one line at the panel's top says it is locked, an Unlock button beside it (architect, 2026-12-28, message 11608).
- What belongs to the canvas or to the next layer stays on: Text's Add text, the ready styles, the Sticker tiles, Draw's kinds, Animate's whole animation and play bar.
- A change a locked text refused is never the style of the next text (`setTextStyle()`).

## What with several layers, some of them locked?
- The controls work on the unlocked ones, as if only they were selected; the line says how many are locked, Unlock unlocks those.
- A group with a locked member is no group to the panel: Opacity, Blend and Order go to its unlocked members, as the stage gives it no group handles either. Animate's Path tab, whose keys are the group's own, is off.
- Group, Ungroup, the clipping mask and Duplicate take the whole selection, as before.

## Where is the lock asked for?
- `assets/js/pg_image_editor_lock.js`, bundled after every part that draws in the panel (only the menu follows): it goes round the finished panels (`drawn()`, `turnOff()`), so a control added to one of them needs no check of its own. A new panel method that takes `(body, layers)` is added to its list.
- `lockPick(layers)` in the layers part is the one question: the unlocked ones, or all when every one is locked; it has the panel show the line (`lockShown`).
- Test: `tests/image_editor_locked_panel_test.php` (Node).

## What does a locked layer still take?
- What it took before from the keys, the menu and the list: duplicate, copy, group, Order in the menu, hide, unlock. Paste style, Delete, the arrows and Enter pass it over, as before.

Related: docs/memory/ui/image-editor-layers.md, docs/memory/ui/image-editor-canvas-adjust.md, docs/memory/ui/image-editor-eraser.md
