---
name: assistant-product-cards-hunt
description: Bug hunt (2026-12-28) of products and variant sets an assistant's card makes or changes (single, set, bulk, API): what was looked at, what was fixed, what was left
module: product_parts, variant_set_change, variant_set_whole
---

## What was looked at?
- The product, variant set and bulk cards of the Workspace against what is written, and the same change over the Site API.
- Tried on a sandbox: a set of 3 by 4, an option added and taken away, a combination given twice, a market price, compare-at price and tax rate cleared, a summed bundle, a stale and a second Apply, Undo of every field, weights typed with a comma, codes with Turkish letters, a bulk change of sixty products, the price history.
- Read, not run: amounts in a second currency. A stop half way through a bulk change left one record unnamed: fixed, `workspace/workspace-bulk-step.md`.

## What was fixed? (#22605)
- A bulk change that named its records and left the scope out reached every record of the kind (`workspace/workspace-bulk-scope-and-empty.md`).
- A percentage of a count was cut one short: 100 by 15% was 114 (`workspace/workspace-bulk-update-rules.md`).
- A field a variant does not take (its own weight, `inventory_quantity`) was dropped and the card said nothing (`workspace/workspace-variant-set-change.md`).
- A card gave a product a code or a barcode of another product, and cut a code over 100 characters (`product-code-unique.md`).

## What was left, and why?
- As on the product screen: a changed address writes no redirect, a bundle may be saved without products.
- A product group renamed by a card to another group's name is written, while a new one is refused; Edit Product Group has no such check either, the API refuses both.
- A weight written "1,299" can mean two figures; the card shows the one it took before Apply.
- Not tried: Apply by a person with fewer rights than the one who asked, a picture that cannot be fetched, a real model or marketplace. Only partly read: `api/resources/product_groups.php`, `change_names.php`.
