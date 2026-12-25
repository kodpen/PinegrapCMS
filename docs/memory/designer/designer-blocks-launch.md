---
name: designer-blocks-launch
description: The launch- block family (Product Launch): six blocks, their interactions, bento-features and the Variant Picker reused, the sticky spec head
---

## What does the family hold?
- `pinegrap/assets/js/style_designer_blocks_launch.js`, the first family in its own file ([[designer-block-family-files]]), group "Product Launch" (`bi-phone`), added in #8052 for the Launch template's rebuild (`plans/design-template-own-looks.md`, L1).
- `launch-hero` (dark band, text `slide-up` on load with stagger, phone `scale` on load over `pg-launch-glow`), `launch-showcase` (picture column `sticky` offset 96 beside `pg-launch-panel` panels revealed on view), `launch-camera` (`parallax` band, photo in the style attribute as on Hero: Image Background, text on `pg-shade-bottom`), `launch-specs`, `launch-box`, `launch-buy` (cards revealed on view, stagger 150).

## Which existing blocks does it reuse?
- The feature tile grid is `bento-features` (Creative): same structure, so a page places it with a view interaction and stagger on its row instead of a copy.
- The colour switch is Marketing's Variant Picker (`variant-picker`, [[designer-block-variant-picker]]); its family block `launch-colours` became that general block in #8781.
- `launch-specs` is not `compare-table`: that one is a check/cross matrix; this one has model heads with prices, `scope="rowgroup"` groups, tabular figures and a sticky head row. Making it an option of the core block needs a core hook (its own step).

## Why is the spec table's head only sticky from 992 px?
- A sticky cell sticks inside its nearest scrolling box: under `overflow-x: auto` (needed on phones) it never meets the window. From 992 px the three models fit, `pg-launch-specs` drops the overflow and makes `thead th` sticky with the body colour behind it.

## Where does a price stand when it wraps?
- `price()` writes the amount and the monthly part as two nodes in a wrapping flex box. Its fourth argument is that box's own classes: `launch-buy` gives `justify-content-center`; `launch-hero` gives `justify-content-center justify-content-lg-start`, as its text is centred under 992 px, and its button row carries the same.
- Centring only the box around it (Price Wrap) is not enough: once the text wraps, the inner box is as wide as the card and its lines start at the left. Seen in Turkish, where the texts are longer.

## How is it checked?
- `tests/designer_blocks_test.php` (family files: builders, rules, classes), `tests/designer_block_families_test.php` (every shipped block draws under Node, its interactions survive `pg_fx_normalize()` unchanged), `tests/design_template_assets_test.php` (rules read as written).

Related: docs/memory/designer/designer-interactions.md, docs/memory/designer/design-template-launch.md
