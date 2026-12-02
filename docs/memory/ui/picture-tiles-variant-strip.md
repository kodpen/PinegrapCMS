---
name: picture-tiles-variant-strip
description: A variant row's picture strip on Add Product (PT6): imageChip() small tiles, drag and keys within a strip, the plus's sheet "Pictures of <variant>", a picture brought there joining the variant only
---

## How is a variant row's strip drawn?
- Only on Add Product's variant matrix: Edit Product and the variant set screens have none (`product-edit-vs-set-edit.md`).
- `imageChip()` in `product_builder.js`: `.pg-pics-vt` 38 px rounded 9, the 320 px thumb, a grip `.pg-pb-chip-move` over the whole tile, the cross `.pg-pics-vt-x` (18 px, media mark tokens) on the tile pointed at or in focus, always on touch. Recipe: backend.src.css "variant strip". As a table row (1024 px up) the strip has room for two tiles and the price box a floor (`product_builder.php`); without them the strip stood one tile a line and the price showed its first digit.
- Saved as before: the hidden `.pg-pb-chip-input` values in the strip's order go out as the variant's images, the first its cover. The storage did not change.
- Sortable on each strip (`initStrips()` after `renderMatrix()`), no group: a tile drags within its own strip only. On the grip the arrow keys move it, Home makes it first, Delete removes it; the place is read out.

## What does the strip's plus open?
- `imageAddChip(variant)`: the dashed plus opens `pgPicsMenu.sheet()` (`pg_pics_menu.js`), "Pictures of <variant>": the card's pictures of that moment in its order, the row's ticked; a click ticks one on (it goes last) or off. A picture the variant has that the product lacks comes after them, ticked.
- "Choose from Files" opens the picker for that strip (`pickerTarget`); "Upload" sends the files like the card (`sendBatch()`, the switch read once) with a bar in a busy tile. Either way the picture joins that variant only, never the card.
- Pure part: `pgPicsMenu.pure.variantMove/variantToggle/variantBring/variantSheet`, pinned by `tests/picture_variant_strip_test.php`. Below 576 px the sheet is the phone sheet.

Related: docs/memory/ui/picture-tiles-card.md, docs/memory/ui/look-mark-over-picture.md, docs/memory/plans/product-picture-tiles-screens.md
