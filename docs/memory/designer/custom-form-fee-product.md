---
name: custom-form-fee-product
description: The product picker that chooses a designed form's fee product (Custom Form Settings, Payment): how the field is drawn and redrawn, its price line, a deleted or missing product
module: form_payments, picker
---

## How is the fee product chosen?
- With the panel's product picker: it searches every product outside the Recycle Bin on the server, by ID / SKU, name and code; empty is "No fee".
- Before, it was a select of the first 2,000 products by name: on a larger shop a later one could not be chosen, and nothing said so (#23441).

## How is the field drawn in the Options panel?
- The `shared_component` action `fee_product_field` answers for one product id: the markup of `pg_picker_field('product', …)` and the product's price in minor units, null for none.
- `_fetchFeeProductField()` asks once for each product and keeps the answer; `_cfPaymentRows()` draws it with "Price: …" under it, as the picker's own line has no price.
- After a pick the setting is written at once and the panel is drawn again when the answer comes; the focus goes back to the box.

## Why does the picker have rules of its own in the designer's stylesheet?
- The Options panel is always dark: the field stands in a `data-bs-theme="dark"` wrapper, and `.sd-prop-control .pg-pfield-…` in `style_designer.css` takes the panel's input look off the search input (it drew a dark box inside a white one). The list's `max-width` follows `--sd-right-width`, so it stays inside the narrowest panel (240px).

## What does a form with a deleted product show?
- In the Recycle Bin: its name with the picker's note. Gone: "Product not found" and its number. The setting keeps the product until another is chosen; no other form finds it in the search.

Tests: `tests/recycled_product_pickers_test.php`.

Related: docs/memory/designer/custom-form-payment.md, docs/memory/ui/picker-product-kind.md
