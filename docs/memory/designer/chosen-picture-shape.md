---
name: chosen-picture-shape
description: A picture chosen for an Image element, or a photo "Describe it" puts in, keeps its shape (#19006, #19007): no size written, the last file's size goes, img-fluid for an unsized one
---

## What happens to an image's size when another picture is chosen?
- `_sdPictureFit(node, was)` (`style_designer.src.js`), for the Options panel's address field (typed, "Select", "Edit in Artifact Canvas") and the double-click's picker (#19027):
  - No size is written. The page keeps the picture's place without one (`picture-place-kept.md`).
  - A width and height that are exactly the last file's pixels belong to that file (the field used to write them) and go. Any other size is the author's and stays, also a width alone.
  - An image left without both gets the class `img-fluid` (`max-width: 100%; height: auto`), as the Assistant's pictures do (`_sdAiPicturePut()`, #18998). Not when it has it or the `fluid` prop, not in a ratio box, its own (`_sdImgInRatio()`) or a parent with the class `ratio`, and not in a design without Bootstrap.
  - The last picture's `srcset` and `sizes` go, else the browser keeps drawing it.
- `was` is `_sdPictureHeld(node)`, read before the address changes: the file's pixels come from the canvas's `<img>`, 0 while it is not loaded or failed, and then the size stays.
- The same address again changes nothing.

## Why img-fluid, when the canvas looks right without it?
- The canvas gives every image `max-width: 100%`, the published page does not: a photo wider than its column ran out of it there.
- A ready block's own classes (`pg-circle-40`, `pg-logo-48`, `w-100`, `pg-ratio-16x9`) keep their size beside it: User Styles come after Bootstrap.

## How does undo go with typing?
- The size and the class change in the address's own undo step, and each key starts again from what the element had before the first one: an address typed back leaves it as it was. The panel's fields are written, not redrawn, so the focus stays.

## What does "Describe it" write?
- `photoFill()` (`style_designer_siterun.js`) writes the address and the alt only, for a free photo and the drawn banner. A block shapes many pictures by a class alone, and a height attribute outranks an `aspect-ratio`.

## What was wrong before?
- The field measured the file and wrote `width` and `height`, over a typed size too: 1600 x 900 in a 696 px column was drawn 696 x 900, and the picture picked next by a double-click took that size.
- A card's photo in "Describe it" was drawn 350 x 900 instead of 350 x 197.

## What is left?
- A page saved while a picture stood in another file's size keeps it: nothing tells it from a typed one. Emptying Width and Height repairs it.
- The Attributes panel's `src` row writes the address alone.

Test: `tests/designer_chosen_picture_test.php`, `tests/site_run_test.php`.

Related: docs/memory/designer/image-size-props.md, docs/memory/designer/picture-place-kept.md, docs/memory/designer/responsive-images.md, docs/memory/designer/site-photos.md
