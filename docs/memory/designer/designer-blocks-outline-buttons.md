---
name: designer-blocks-outline-buttons
description: Why a ready-made designer block writes no btn-outline-primary or btn-outline-secondary button (dark mode without a colour palette) and which filled class each button takes
---

## May a ready block write an outline button?
- No. `btn-outline-primary` is 3.43:1 and `btn-outline-secondary` 3.29:1 on the dark page without a colour palette, less on a grey band; a button's text needs 4.5:1. A palette lightens both in dark mode, plain Bootstrap does not (#18774).

## Which class does the button take instead?
- The main action of a block or of a card: `btn-primary`. Any other: `btn-secondary` ([[designer-blocks-second-button]]).

Related: docs/memory/designer/designer-blocks-small-primary-text.md, docs/memory/designer/designer-block-theme-colours.md
