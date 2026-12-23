---
name: designer-blocks-second-button
description: The second button of a ready-made designer block is filled (btn-secondary), never btn-outline-secondary: 3.29:1 in dark mode without a colour palette; day strips, chips, what stays outlined
---

## Which class does the second button of a ready block take?
- `btn-secondary`, beside a `btn-primary` one. `btn-outline-secondary` is grey text on the page: 3.29:1 on the dark page without a colour palette, 2.84:1 on a grey band, where small text needs 4.5:1. White on the filled grey is 4.69:1 in both modes.
- The same for the small filter and category links of a block (Market, Real Estate, Social, Ski Resort).
- `tests/designer_blocks_small_text_test.php` reads every `assets/js/style_designer_blocks_<family>.js` and fails on `btn-outline-secondary`.

## How are two filled buttons told apart?
- By the blue against the grey, and by their words; the main one stands first.
- Where the filled one marks a state (the day strip of the Planetarium's dome shows), the colour is not the only sign: the current day is also `fw-bold` and underlined, beside its `aria-current`.

## What stays outlined?
- `btn-outline-primary` (3.43:1) in the family files, and `btn-outline-secondary` in the general blocks of `style_designer.src.js`.

## Does a saved design change?
- No: the class is markup, copied into the page when the block is dropped ([[designer-blocks-small-primary-text]]).

Related: docs/memory/designer/designer-block-theme-colours.md, docs/memory/designer/designer-block-theme-surfaces.md
