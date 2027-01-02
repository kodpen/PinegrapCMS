---
name: money-box-lone-zero-click
description: A click in a money box that holds only its zero selects the zero, so the typed price replaces it; before, 25 typed after the click became 250
---

## What happens at a click in a money box that shows 0?

- `backend.src.js` (`loneZero()`, #24407) selects the zero, as the Tab key does, so the first digit typed replaces it.
- The figure stands at the right edge of the box: a click in the empty part put the cursor before the zero, and 25 became 250, 100 became 1,000. Seen on Add Product (price, extra shipping cost) and the rates of Add Shipping Zone.
- Any other figure keeps the cursor where the click was. The mask itself: `money-field-input-mask.md`.
