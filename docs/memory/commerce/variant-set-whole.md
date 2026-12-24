---
name: variant-set-whole
description: A variant set made whole in one request or card: axes, options and the category by name, made when missing and never twice; shared fields; each variant's barcode, pictures and price
---

## How is an axis named?
- By its ids, as before, or by its words: a variant's `attributes` pair is {attribute_id, option_id} or {attribute, option}; `price_rules` take the words too. `axes` ({name, options}) says the order of the attributes and of the options, and holds the rows to it.
- An attribute or an option the shop has is found by its words: spaces, capital letters, the Turkish I and the German ß do not make another one ("Beden", "beden ", "BEDEN"). One it has not is made with the set.

## What if one variant cannot be written?
- The whole set is refused with a sentence that names the variant, before anything is written: no attribute, option or category is left behind.

Related: docs/memory/commerce/catalog-variant-set-writer.md, docs/memory/workspace/workspace-variant-set-change.md
