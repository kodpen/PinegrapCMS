---
name: product-attribute-overview
description: Product attributes as a whole (color, size, the models a product fits): kind, use and meaning, the decision that binds them, which function and which memory file holds each part
module: product_attributes, product_attribute_kinds, product_attribute_choice
---

## What is a product attribute?
- A property with a list of options (Color: Red, Blue), kept on the Product Attributes screen and given to a product on Create / Edit Product. A product group whose products differ by their options is a variant set (`products-variant-model.md`).
- Each attribute has three settings: a kind (how an option is drawn: text, color, swatch, button, number, yes/no), a use (a choice of the shopper, a quality of the product, or a view) and a meaning (color, size, gender … for feeds and marketplaces).

## Which decision binds it?
- `workflow/decisions-made-schema-116.md`: the columns of kind, use and meaning.

## Which file holds each part?
- Settings, who reads them, what is refused: `product-attribute-kinds-model.md`.
- Attributes no shopper chooses by, the lock: `product-attribute-several.md`; their ticks on a product: `product-attribute-several-on-product.md`.
- Panel: the attribute's screens `product-attribute-kinds-screens-panel.md`; checking and saving options `product-attribute-options-save.md`.
- Shop: the classic product page `product-attribute-kinds-classic-page.md`, the designed one `designer/product-choice-by-kind.md`; both draw one option with `includes/fn/product_attribute_choice.php`. The "No Thanks" option: `product-attribute-no-thanks.md`.
- The title shown and "Title: option": `product-attribute-title.md`.
- What leaves the shop: the meaning in feeds and marketplaces `product-attribute-meaning-goes-out.md`; several options of one attribute `product-attribute-several-goes-out.md`.

## What must a new reader or drawing do?
- Read a setting with `pg_product_attribute_setting()` and compare with the constants `PG_ATTRIBUTE_…`, never with a literal.
- Never offer a quality or a view as a choice (`pg_product_attribute_without_several()`).
- Draw an option by `pg_product_attribute_option_drawn()`: without its color or picture it is a button with its label.
- Keep a shop of text attributes as it was: the same markup, no further query.
