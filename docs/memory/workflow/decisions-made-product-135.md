---
name: decisions-made-product-135
description: Decisions made, product part 135 (2026-12-01): a product's "Short Description" is called "Product Name" and comes first; a files-only move to the Recycle Bin asks without the typed word
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. An earlier part: `decisions-made-product-133.md`.

## What is the product screen's name box called? (owner, 2026-12-01, agent channel poll 13, message 254)
- Before: Add Product had no box called a name. The first required box was "Product ID / SKU" (`products.name`); the name a customer sees in the catalogue and the cart went into "Short Description" (`products.short_description`).
- How it came up: the architect's tour of dev.pinegrap.com on 2026-12-01; a first-time merchant does not find where the name goes.
- The question: whether "Short Description" is called "Product Name" on the screen and moved to the top, with no change to data or schema.
- Owner: "Evet, \"Ürün adı\" olsun".
- Decided: in the panel a product's `short_description` is "Product Name" (Turkish "Ürün adı"), the first box of the product screen; "Product ID / SKU" comes second and stays the required one.
- Running sites: nothing stored changes; the API's field names, import and export keys and the site's templates stay.
- Plan: `plans/product-name-field.md`, step PN1.

## When does a move to the Recycle Bin ask for the typed word? (owner, 2026-12-01, agent channel poll 15, message 256)
- Before: the File Manager asked for the word "CONFIRM" for every move to the Recycle Bin, one document included, while emptying the bin asked without it.
- How it came up: the same tour; nine test files could not be binned without typing the word, though the notice offers "Undo".
- The question: whether the word stays only for moves that touch the site (a folder or a page) and files are confirmed by the button.
- Owner: "Evet, dosyada yalnız düğme".
- Decided: a selection of plain files is moved to the bin with the window's button alone. The word stays when the selection holds a folder, a page, a short link, a product or a product group, and for a delete that skips the bin. Emptying the bin is unchanged.
- Running sites: nothing stored changes.
- Plan: `plans/file-bin-confirm-word.md`, step BW1.

Related: docs/memory/workflow/decisions-made-product-133.md, docs/memory/plans/product-name-field.md, docs/memory/plans/file-bin-confirm-word.md
