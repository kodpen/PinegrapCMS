---
name: product-attribute-kinds-screens
description: How the panel screens of the plan product-attribute-kinds are put together: the Product Attributes list, Create and Edit Product Attribute, the attribute and picture cards of Edit Product
priority: 6
---

## What holds for all of them?
- No new screen and no new menu entry. Each part is copied from the Design examples screen (`design_examples.php`) and keeps `ui/screen-composition-rules.md`; a part that screen lacks is asked of the architect.
- The owner said yes to a drawing of these screens (2026-12-25). It showed the order of the parts, not the look: the look is the panel's.

## The Product Attributes list (`view_product_attributes.php`)?
- Two columns join the name: "Kind" as a badge, and "What for" in words, a view's as a green badge. The options column shows the first options as they will be drawn (dots, swatches, buttons), then "+N".
- The inline edit keeps what it edits today; kind and use are changed on the form only.

## Create and Edit Product Attribute (`includes/forms/product_attribute_form.php`)?
- The cards stay in today's order: "Name and label", then the new card "Kind", then "Attribute Options", then "Summary".
- "Name and label": Attribute Name, Attribute Label, then "What for" as three choice cards in a row ("Choice cards" pattern), each with one sentence: "Shoppers choose by it" (size, colour; the choice decides the product), "A quality of the product" (material, the models a part fits), "A way to look at the product" (lit and unlit, on a model; it changes the picture, not the product).
- Under "A quality of the product" the switch "A product can have several of these" stands where it is today. Then the select "Meaning" with its help line.
- "Kind": six choice cards in a row, each with a small sample: Text, Colour, Swatch picture, Buttons, Number with a unit, Yes or no. "Number with a unit" opens the field "Unit". A view offers Text and Buttons only.
- "Attribute Options": the rows of today (drag handle, Option, 'No Thanks' Option, Remove). Colour adds "Colour" (a colour field with its hex value) and "Second colour" (the button "Add", then the same field); Swatch picture adds a picture from Files; Number types a number. A view's rows have no 'No Thanks' Option and show "{n} of {m} products have a picture"; the first row carries the badge "Shown first".
- A view gets the card "On the site" after the options: the switches "Show in product lists" and "Show on the product page", and the choice "In lists: a switch / the other picture on hover".
- Last, a line "On the site it looks like this" with the options drawn as the shop draws them.
- A refusal is a sentence at its field, as the mark's refusal today.

## Edit Product (`product_builder.php`)?
- The attribute card (`pg_pb_render_attribute_card()`) keeps its rows. A colour or swatch option's chip shows its dot. A `number` attribute takes a typed number and finds or makes its option.
- A view attribute's row has no option to pick: it shows one slot an option, each with the option's name, the bound picture's thumbnail and "Change" or, empty, "Choose a picture". The choice is among this product's pictures; a picture taken off the product leaves its slot.
- The picture picker (`pg_pb_render_image_picker()`) keeps its tiles, cover first. The tiles are dragged into an order; a tile opens the field "Alt text", and shows a small badge when a view's option is bound to it. The badge only shows the binding; it is changed in the attribute's row.

## What does a screen step's PR say?
- Its "Screen check" for each screen it touched, and where it left this description, why.

Related: docs/memory/plans/product-attribute-kinds.md, docs/memory/ui/screen-composition-rules.md, docs/memory/commerce/product-attribute-options-save.md
