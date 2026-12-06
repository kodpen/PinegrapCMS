---
name: catalog-starter-stretched-link
description: How the catalog card starters' product name link covers the whole card, and the picture tiles fix (#13819): the label inside a covering overlay
module: widgets_starters
---

## How does a catalog card's link cover the card?
- The product name's link is a Bootstrap `stretched-link`; its `::after` covers the nearest positioned ancestor, so between the link and the card only an element filling the card (`position-absolute top-0 bottom-0 start-0 end-0`, no margin) may be positioned.
- Picture tiles: the label sits unpositioned inside such an overlay (`d-flex align-items-end p-2`); before #13819 the label itself was absolute and only it opened the product. `tests/widget_starters_stretched_link_test.php` pins this for every catalog starter; tiles kept before the fix stay as stored.
