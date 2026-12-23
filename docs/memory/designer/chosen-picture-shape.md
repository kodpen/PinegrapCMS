---
name: chosen-picture-shape
description: A picture chosen for an Image element, or a photo "Describe it" puts in, keeps its shape (#19006, #19007): no size written, the last file's size goes, img-fluid for an unsized one
---

## What happens to the size when another picture is chosen?
- Nothing is measured and written any more: the file's size as `width`/`height` attributes held the height while a column narrowed the width (1600 x 900 in a 696 px column was drawn 696 x 900). The page keeps the picture's place without them (`picture-place-kept.md`).
- An image left without a width and a height gets its `fluid` prop (`img-fluid`: `max-width: 100%; height: auto`), as the Assistant's pictures do (#18998).
- A size the author typed stays, also a width alone.

Related: docs/memory/designer/image-size-props.md, docs/memory/designer/picture-place-kept.md, docs/memory/designer/responsive-images.md
