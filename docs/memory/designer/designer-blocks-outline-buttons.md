---
name: designer-blocks-outline-buttons
description: Why a ready-made designer block writes no btn-outline-primary or btn-outline-secondary button (dark mode without a colour palette), the class each button takes, toggle labels, figures on grey
---

## May a ready block write an outline button?
- No, in any form: the class, the `variant: 'outline-…'` of a Button component, `kit.btn(text, 'outline-…')`. `btn-outline-primary` is 3.43:1 and `btn-outline-secondary` 3.29:1 on the dark page without a colour palette, 2.96 and 2.84:1 on a grey band; a button's text needs 4.5:1. A palette lightens both in dark mode, plain Bootstrap does not (#18774, PR #18814).
- The variant values keep their meaning: a page builder may still choose an outline button.

## Which class does the button take instead?
- The main action of a block or of a card: `btn-primary` (4.50:1). Any other: `btn-secondary` (4.69:1, at least 4.5:1 with every palette). See [[designer-blocks-second-button]].
- With some palettes the filled grey reads a little less than the outline did (Nordic, dark: 7.22 to 5.53:1), still above the minimum.

## What about a toggle, where the chosen label must show?
- Not `btn-secondary`: its chosen state is nearly the same grey.
- `pricing-toggle`: the labels stay `btn-outline-primary`, and their `btn-group` is `bg-body` with `data-bs-theme="light"`, so it is a light capsule in both modes: 4.50:1 for both states, the chosen one filled.
- `appstudio-switch`: `btn border` (the page's text colour); its own rule fills the chosen one with the primary.
- A pause button (`btn-check`) may be `btn-secondary`: its icon changes.

## Which colour does a large figure take on a grey band?
- `text-body-emphasis`: the primary is 2.96:1 on `bg-body-tertiary` in dark mode and a large figure needs 3:1 (most read numbers, Bento Features, Stats: Progress). On the page or a card it may stay primary.

## What guards it?
- `tests/designer_blocks_outline_buttons_test.php` builds every block of the palette under Node with the designer's own code and reads its tree, so a new block is checked without being named. `tests/designer_blocks_small_text_test.php` reads the family files without Node.

Related: docs/memory/designer/designer-blocks-small-primary-text.md, docs/memory/designer/designer-block-theme-colours.md
