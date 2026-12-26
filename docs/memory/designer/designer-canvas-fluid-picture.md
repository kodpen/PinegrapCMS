---
name: designer-canvas-fluid-picture
description: Why a picture in text-center stood left on the canvas and centred on the page: an img-fluid picture is on the text line there too, its wrapper see-through; where a picture stays a block
---

## How does the canvas place an img-fluid picture?
- As the page does, on the text line: `text-center` or `text-end` around it moves it, two pictures stand side by side, `width: 50%` is half of the parent. `_sdCanvasFidelityPass()` makes the wrapper of an inline-level element in plain block flow see-through (`sd-fx-inline sd-fx-flat`), and such a picture is now one.
- Before, IFRAME_CSS made every picture `display: block`: "Launch: Product Hero" had its picture at the left on a wide canvas while the page centred it.

## Which pictures stay a block on the canvas?
- One without `img-fluid`, and one whose wrapper sits in a card, a flex or a grid parent: there the wrapper is the box and a line in it would add the gap under the picture. The conditions are in `:where()`, so a display class on the picture still wins.

## What did not change?
- Selecting, dragging, undo and a width from the panel (120px, 50%) gave the same tree and values as before. Of a see-through wrapper the chrome is placed by the picture's own box (`_sdBoxRect()`).

## Test?
- `tests/designer_canvas_bootstrap_layout_test.php`.

Related: docs/memory/designer/designer-canvas-page-parity.md, docs/memory/designer/designer-canvas-style-designer.md
