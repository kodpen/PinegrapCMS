---
name: assistant-photo-shape
description: A photo or drawing the Studio Assistant puts into an image keeps its shape (#18985): the size it writes comes with img-fluid, and which images keep what their author gave them
---

## Why was a photo put into an image stretched?
- `_sdAiPictureAll()` (`style_designer.src.js`) writes the file's size as the `width` and `height` attributes when the image has none. Without `img-fluid` nothing says `height: auto`: a column narrower than the photo holds the width, the height stays (1600 x 900 in a 696 px column was drawn 696 x 900).

## What is written now?
- The size together with the image's `fluid` prop (`img-fluid`: `max-width: 100%; height: auto`).

Related: docs/memory/designer/assistant-page-photo.md, docs/memory/designer/image-size-props.md, docs/memory/designer/picture-place-kept.md
