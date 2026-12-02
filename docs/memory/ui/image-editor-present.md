---
name: image-editor-present
description: Present (AN8): scenes full screen, keys, swipes, transitions, reduced motion, the bar and doc.present; the PDF (M.pdfFile()); "All scenes as a PDF…" and the still note (CP3)
module: image_editor
---

## What is Present?
- Part `present` (`pg_image_editor_present.js`, labels `pg_image_editor_strings_present()`, model section `PRESENT`). A Present button in the top bar on a canvas with two scenes or more (`presentOffered()`); editor only, nothing on the live site (owner, #4714).
- It opens `.pgie-present` over the editor and asks the browser for full screen on it; without the Fullscreen API the box fills the editor. Leaving the browser's full screen (its own Escape) closes Present; the editor's own full screen stays.
- Its bar and the play options kept as `doc.present` (auto, stay, loop): `image-editor-present-bar.md`; the Slides view's Present outside the editor follows them too (`platform/canvas-slides-preview.md`).

## How does it move between scenes?
- `M.presentKey()`: Space, Enter, Right, Down, Page Down next; Left, Up, Page Up, Backspace previous; Home, End; Escape closes. A focused button keeps its own Enter and Space. Its keydown never reaches the editor.
- `M.presentGesture()`: a press that moved under 10 px is a tap (next), a mostly sideways move of 40 px or more a swipe (left next, right previous). No wrap at either end (`M.presentGo()`).
- Each scene plays its motion once and holds its end. Moving forward draws the whole animation's moment over the previous scene's transition (`M.presentTime()`), so the transition shows; going back or jumping shows the scene alone. With `prefers-reduced-motion: reduce` every scene is drawn at rest.
- Frames come from `renderFrame()` on the visible canvas, letterboxed by `M.presentFit()`, at most 2560 px on the long edge; a frame still drawing lets the next animation frame pass.

## How is the PDF made?
- `ANIM_FORMATS.pdf` with `needs: 'scenes'`: the dialog passes `scenes` in the caps, so PDF is offered only with two scenes or more; a chosen PDF falls back to GIF once the scenes are gone. No rate or repeat chips; the estimate and the progress note say pages.
- `animJob()` hands a PDF to `pdfJob()`: each scene at rest (`renderFrame(null, …, M.sceneView())`) on white, `toBlob('image/jpeg', 0.9)`, then `M.pdfFile(pages)` on the page (no worker). A page is the picture's size at 96 px an inch; the JPEG goes in as `DCTDecode` unchanged.
- The estimate encodes the middle scene's page and multiplies. Save to Files: action `animation` tells a PDF by `%PDF-` and keeps it under `.pdf`.

## What does an output say it took? (CP3)
- "All scenes as a PDF…" under the Save arrow, before "Export settings…" (order 40, `image-editor-presentation-save.md`), on a canvas of two scenes or more where Save animation is (`M.scenesPdfOffered()`): it opens Save animation with PDF chosen (`openAnimation('pdf')`, `M.animSwitch()`); `pdfJob()` stays the only PDF writer.
- The sound part's wrapper hands the format on (`openAnimation.apply(this, arguments)`). The chevron is drawn when only a part offers an item (`partsMenu()`: a new canvas not yet saved) and again when the count crosses one. A channel's menu keeps to its own.
- A still picture of such a canvas (Save, Save a copy, Save to Files, Download; `Editor.stillNotes` through `stillSay()`) adds once an editor, on a line of its own under the line it shows: "The picture is scene {n} of {total}. For all of them: All scenes as a PDF." (`M.sceneStillNote()`), the last words a button to the row's action, the line kept 10 s. Without Save animation only the first sentence. One scene: no row, no note.

## Where is it tested?
- `tests/image_editor_present_test.php`: the fit, keys, gestures, moves, the moment with its transition, the PDF read back (xref offsets, page sizes, the JPEGs byte for byte), PDF offered only with scenes, the labels. The CP3 row and note: `tests/image_editor_scenes_test.php`.

Related: docs/memory/ui/image-editor-present-bar.md, docs/memory/ui/canvas-presentation-doors.md
