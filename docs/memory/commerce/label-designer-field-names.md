---
name: label-designer-field-names
description: The Label Designer names a selected element in the panel's language: the field as on its chip, the kind of element, the Align and Weight choices; one list for chips and head
---

## What does the head of a selected element say in the Label Designer?
- The kind of element and the field's name as its chip shows it, both in the panel's language: "Image — Product Image", "Metin — Ürün Adı". A text typed by hand, a rectangle and a picture of its own have no field and say the kind alone.
- Before, it printed the stored type and key ("image — product_image") and `text-transform: capitalize` drew them as "Image — Product_image", "İmage" in a Turkish panel (#20312).

## Where do the names come from?
- `backend.src.js`, beside `LabelEditor`: one list of the fields' names and one of the element kinds, read by the chips of `editBarcodeTemplate()`, the head and the sample text on the canvas. A new field gets its name there and nowhere else.
- The template keeps the keys (`field`, `type`, `align`, `fontWeight`): only what the screen shows is translated.
- No name is capitalized by a style sheet: the letter a capital becomes depends on the language (i, ß, Greek accents).

Related: docs/memory/commerce/barcode-label-print-escaping.md
