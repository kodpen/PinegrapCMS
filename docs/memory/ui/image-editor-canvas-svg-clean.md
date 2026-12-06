---
name: image-editor-canvas-svg-clean
description: A kept Artifact Canvas document's svg layers and SVG definitions go through pg_svg_sanitize() when stored and when handed back (#13864)
module: image_editor
---

## Is a kept canvas document's SVG sanitized?
- Yes (#13864): an `svg` layer's `markup`, `doc.svgDefs` and `doc.svgRootId` are cleaned before the document is stored and again when it is opened.
