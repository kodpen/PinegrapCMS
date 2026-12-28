---
name: product-attribute-kinds-hunt
description: Bug hunt (2026-12-28) of the kinds of a product attribute (choice, quality, view, pictures' alt texts) from the panel to the shop: what was fixed, read clean and left
---

## What did the hunt of an attribute's kinds fix (#22449)?
- A label saved with a colon ("Light:") stayed in the site's language on a translated page where it stands alone: a view's switch, the range's group name, the yes or no tick and their chips. The colon was cut before the translation was looked up.
- The chip of a chosen option ("Color: Green") was never translated: the joined line is no text of Translations.
- The classic product page's script put labels, option names, the product's name and its descriptions back into the site's language.
- A yes or no and a number attribute refused the 'No Thanks' option their own form offers, so a product without the attribute could not be chosen; an imported yes and no pair refused every rename.
- The preview on Edit Product Attribute said "Color::".
- A filter chip with a long option was one line wide and made the list wider than a phone (2885 px at 255 letters).
- Removing an option of a quality or a view warned that its products can no longer be chosen in their variant set, which is true of a choice alone.

## What was seen clean, on a sandbox?
- Designed and classic product page: view, dots, buttons, qualities, picture and alt text in two languages, prices, struck options. No script errors, nothing wider than 390 px.
- The list: a choice and a quality together, range ("10,5" typed in German), tick, dots, a view's id or a deleted option in the address (no products, "#17" on the chip, no error).
- After use: color to number or yes/no, choice to quality or view, and view to quality with pictures are refused with the reason; number to text and back keeps the amounts. A deleted option leaves its products and is no product group's default any more.
- 60 options, a name of 100 and an option of 255 letters, a name or an option given twice. The attribute list and form at 390 and 1440 px, light and dark, Turkish and German.
- Copy of a product: options, a view's pictures, alt texts and their order.

## What was read clean, in the code alone?
- Import of a variable product whose axis is a quality or a view: refused with the attribute's name. The option an import finds or makes. Bulk copy with another option.
- Marketplaces' matching by name and meaning, Google's values and the JSON-LD, alt texts written from the Workspace.

## What was left?
- The German panel shows the newer attribute texts in English until the pack's next top-up (`core/lang-pack-german.md`).
- The product list's Excel file (`export_products.php`) has no attributes in it, so there was no export of them to walk.

Related: docs/memory/commerce/product-attribute-overview.md, product-attribute-title.md, product-attribute-kinds-model.md
