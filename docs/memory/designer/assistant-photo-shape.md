---
name: assistant-photo-shape
description: A photo or drawing the Studio Assistant puts into an image keeps its shape (#18985): no width and height are written, an unsized image gets img-fluid; what the author gave stays
---

## What does Apply write into the image?
- `_sdAiPicturePut()` (`style_designer.src.js`, called by `_sdAiPictureAll()`): the address and the alternative text. The file's size is not written.
- An image with no width or height of its own gets the class `img-fluid` once, so a wide photo stays in its column on the published page too (the canvas alone holds every image at 100 %).
- No class: an image with a size of its own, one with the `fluid` prop, one in its own ratio box, and every image of a design without Bootstrap (`_sdUsesBootstrap()`), where the site's own CSS sizes pictures.
- A bare `<img>` (semantic node) takes the address and words in its Attributes entries (`_attrs`), where the canvas reads them.

## Why no width and height?
- Written as attributes they hold the picture in another shape wherever something gives it one of the two. A photo of 1600 x 900 in a 696 px column was drawn 696 x 900; in a 4x3 ratio box the box itself became 1600 x 900; under a `max-height` of 250 px it was 696 x 250; a class with `aspect-ratio` alone lost its ratio.
- `img-fluid` beside the size mends only the first and the last of these.
- The page does not need them: the published page keeps a picture's place from the file's own size (`picture-place-kept.md`).

## What does an author's own shape do?
- A fixed `width` / `height`, `object-fit` with a height from a class or a style, `h-100` in a box, a `max-height`: as before the photo. A fixed size without `object-fit` still squeezes a photo of another shape; that is the author's size.
- An image that got a size from an earlier picture (the picture picker, an older Apply) counts as sized and keeps it.

## Tests?
- `tests/designer_ai_picture_shape_test.php` runs the function under Node.
- On a sandbox: a proposal of `draw_illustration` operations opened with `edit_system_style.php?id=…&page=…&ai_proposal=…`; the Assistant tab must be on (Workspace on, an assistant set up), and `ai_photo_keep` may be answered by the browser script where the server cannot draw.

Related: docs/memory/designer/assistant-page-photo.md, docs/memory/designer/image-size-props.md, docs/memory/designer/picture-place-kept.md
