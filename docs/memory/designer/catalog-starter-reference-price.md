---
name: catalog-starter-reference-price
description: The reference price line in the catalog listing's three gallery starters (Card grid, List with the picture beside, Picture tiles): the box with the price, level buttons, the colour on a picture
module: widgets_starters
---

## Where is the line?
- Under the price, in one box with it (`_pg_st_card_price()`): `__reference_label`, then `__reference_price`, in a `pg-hide-if-empty` element (`_pg_st_reference_line()`, shared with the product page's starters). Before, a listing made from a starter showed no reference price, though the default layout did.
- A product without a reference price keeps the gaps it had. Saved pages do not change; Try and Keep bring the line.

## How do the buttons of a row stay level (Card grid)?
- The price and button row aligns to its foot (`align-items-end`), so a second line under the price does not lift the button. The price box is `col`: it takes the free width and the line wraps beside the button instead of pushing it to a line of its own.

## Why is the text on Picture tiles not muted?
- The label is `bg-body bg-opacity-75` on a picture. In the dark scheme over a white picture `text-body-secondary` has a contrast of 3.7:1, under the 4.5:1 of WCAG AA; `text-body` has 5.2:1 at the least, over a white or a black picture in both schemes. The price and the line are both `text-body`, told apart by weight.

## Why did Picture tiles draw no card at all?
- Its frame had `ratio-4x5`, which Bootstrap does not have (only 1x1, 4x3, 16x9, 21x9), so the frame, and the tile that is only the frame, was 0 px high. It is `ratio-1x1` now; `test_widget_starters_picture_ratios_exist` checks every starter. Tiles kept before stay as stored: pressing Try and Keep again repairs them.
