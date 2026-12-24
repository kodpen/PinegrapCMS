---
name: catalogue-reorganised-hunt
description: Bug hunt along one path (2026-12-24): a shop renames, moves, merges, splits and takes off product groups before the season; the notice a product save shows, and what follows a group
---

## What does saving or creating a product say?
- A sentence of its own that names the product by its short description, the name the operator typed: "Product saved: Wall Clock". The SKU stands in only when the product has no short description.
- The Site Log keeps its own line, "product (PGS-2003) was updated", for the reader of the log. A log line is never passed to `add_notice()`.

Related: docs/memory/commerce/product-groups-hunt.md, docs/memory/commerce/product-group-edit-checks.md
