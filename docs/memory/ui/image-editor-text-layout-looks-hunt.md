---
name: image-editor-text-layout-looks-hunt
description: The hunt of the Artifact Canvas looks of words and layout (Curve, fills, Echo, Splice, Highlight, By letter, Layouts, Devices, Copy style, Looks): fixed, read clean, left
module: image_editor
---

## What was looked at?
- Two effects on one text, words of other scripts, a text or font changed after the effect, layouts and devices, a style passed between kinds, a Look after a Look; the stage and the saved picture compared by pixels in Chromium (#22783, 2026-12-28).

## What was fixed?
- Emoji, flags and accented letters fell apart when curved, spaced, typed or shown by letter; Hebrew and Arabic read backwards there, and Arabic lost its joined shapes: `image-editor-text-letters.md`.
- The saved picture lost the dot of the Turkish i in fonts whose small i is a capital: the same file.
- A text with a picture fill that does not load was nearly invisible on the stage: `image-editor-text-fill.md`.
- A Look left a text's gradient, outline, echo, splice, highlight and gradient background in the old colours, often unreadable: `image-editor-looks.md`.

## What read clean?
- İ, ı and ß, two lines, an empty text, 300 characters, a missing font; every effect with every entrance.
- The five devices with a tall, a wide, a missing and no picture, turned and resized; the 12 layouts put on, changed and undone.
- A style onto several layers, a shape, a line and a locked text; two Looks, undone and done again; the eyedropper without the browser's own picker.
- Save, open again, a version restored; the saved SVG opened alone; the drawing at 390 px.
- A scene with any of these effects goes into a presentation as a picture (`slideBox()`, read, not opened in PowerPoint).

## What was left?
- Both faults left here are fixed: a Look keeps locked layers (`image-editor-looks-locked.md`), and a Hebrew text's outline reads from the right (`image-editor-outline.md`).
- A Look leaves a text's shadow and the vector paths in their colours.
- A device's long address is cut by UTF-16 units (`deviceAddressFit()`), so an emoji at the cut may break; `lookGroundOf()` reads a turned shape as if it were straight.

Related: docs/memory/ui/image-editor-modern-looks.md
