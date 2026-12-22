---
name: pinegrap-ai-product-pictures
description: Plan (owner 2026-12-22): Pinegrap AI makes products with pictures: guide lines and name fields, pictures in bulk rows, a placeholder, a no-picture warning, pictures for many products; AP1-AP5
priority: 6
---

## What is asked?
- Owner (2026-12-22, agent channel message 5164): he asked Pinegrap AI for ten sample boutique products. They were made off sale, without pictures; asked why, it said it could not make pictures, then that it could have drawn them on the Artifact Canvas. He sent the talk to be made a development plan.
- Read against the code by the architect:
  - A product change already takes `images`, on a create too (`workspace/workspace-product-reach-change.md`), and Pinegrap AI can keep a canvas drawing as a file; but its guide (`ws_ai_changes_guide()`, `includes/workspace/ai.php`) has no line on these kinds, so it did not offer them and said it could not.
  - It wrote the product's name into Product ID / SKU (`products.name`) and a sentence into Product Name (`short_description`, the name customers see; `commerce/product-name-label.md`): the card listed "Silk Scarf Ivory", the made records read "Ivory silk scarf with a hand-rolled edge".
  - A bulk card of new products carries no pictures, and one card cannot give many products their pictures.
  - No screen says a product goes on sale without a picture.

## What does every step keep?
- No schema change. Pinegrap AI adds no picture on its own: it offers the choice (no pictures, files already on the site, placeholders) and the person approves the card, as for every change.
- A picture is a file the image picker offers the person who applies the card (`ws_pr_check()`); nothing is fetched from another site.
- Before a step, check the open PRs on its files; the parity steps PP4f and PP5f work in the same folder.

## Which steps are there?
- AP1 (S) The guide and the field names. `ws_ai_changes_guide()` describes the product kinds it lacks (pictures, options, compare-at price, prices by market, catalog name), says that a drawing kept from the Artifact Canvas is a file a product can take, and names the two name fields as the panel does. The product kind's field descriptions and the bulk card's sample say "Product Name" and "Product ID / SKU". A test pins the lines.
  - Its PR also proposes, in its body and for the owner to place, one line for Pinegrap AI's general instruction (his text, changed by him alone): never say that something cannot be done before reading the tools offered.
- AP2 (M) after AP1: a bulk row of new products carries `images`, written once each product is made, with the single create's checks; the card's sample says how many pictures a row brings.
- AP3 (M) after AP2: a placeholder. A row may ask for one; the server draws a plain tile with the product's name (`includes/fn/image_draw.php`) and keeps it in one folder, "Product placeholders", made on first use. A picture in that folder is a placeholder everywhere it is read; no mark is stored.
- AP4 (S) after AP3: a product put on sale with no picture, or with only a placeholder, gets a warning line, never a refusal: on Edit Product, in the Workspace's quick create and on the change card that puts it on sale. The products list gets a filter for it.
- AP5 (M) after AP2: one card gives many products their pictures: rows of a product and its file names, one approval. A read tool pairs the image files of a folder with products by SKU at the start of the file name; Pinegrap AI proposes the pairs it found and names the files it could not place.

## Close-out
- Each step writes its file in `workspace/` and corrects `workspace-product-reach-change.md` and `workspace-bulk-create.md`. By the architect after AP5: this file is deleted.

Related: docs/memory/workspace/workspace-product-reach-change.md, docs/memory/workspace/workspace-bulk-create.md, docs/memory/plans/pinegrap-ai-claude-parity.md
