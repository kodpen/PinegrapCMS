---
name: image-editor-drawing-words-hunt
description: Bug hunt of a drawing on the Artifact Canvas: its import, the words taken out of it, and its saved picture against the canvas; what was looked at, fixed and left (#22653)
module: image_editor, image_editor_words, image_draw
---

## How was it looked at?
- About 35 small drawings in Chromium on a sandbox: the file itself against the import, "Take the words out", Break apart, a save as SVG and that file opened again, by pixels more than 64 of 255 off. Nested groups, transforms, `use`, symbols, clips, masks, patterns, gradients, filters, sheets, units, no view box, stacked `tspan`s, Turkish letters, an ampersand, letter spacing.
- Clean: all of those but the faults below. Words taken out differ by 0.4 to 4 % at letters' edges only (Arial becomes the site's sans font).

## What was fixed?
- The look a root gives by style, class or opacity; a colour such as `#abc` changed when an id had those letters; `preserveAspectRatio`; percentages and units; a layer's opacity lost in a saved SVG over the element's own; a nested `svg` lost by Break apart; the panel's colour without effect on a part coloured by a style or a rule; a hidden, grouped or moving drawing that Break apart showed, ungrouped or stopped. The rules: `image-editor-svg-look.md`.

## What was left?
- A `tspan` with `display="none"` becomes visible when the words are taken out.
- Spaces kept by `xml:space="preserve"` or `white-space: pre` become one.
- A text with `text-anchor: end` and letter spacing stands some 8 px off as a text layer.
- A clip, mask or filter on the root is lost by Break apart; a rule through the root's class is not matched after an import.
- `switch` shows its later children too: the sanitizer drops what chooses between them.

## What was not tried?
- The server's painter: the sandbox had GD without Imagick, so only its plan and layout functions ran in the tests. A font really fetched, and a picture translated by a real model.
- A text measured anew after it was turned.

Related: docs/memory/ui/image-editor-svg-look.md, docs/memory/ui/image-editor-svg-words.md, docs/memory/workspace/agent-canvas-words-apart.md, docs/memory/platform/image-server-draw.md
