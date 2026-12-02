---
name: product-attributes-first-use
description: Plan, step PA1: Commerce › Product Attributes on first use: an attribute without a Label prints no heading in three places; nothing says what Name, Label and 'No Thanks' Option do
---

## What did the tour find? (architect, 2026-12-02, dev.pinegrap.com, wide and 375 px)
- Label is optional, and it is what the customer sees. An attribute saved without one is shown by its name in seven places that each repeat the rule: `includes/fn/widgets_catalog.php` twice, `widgets_lists_product.php`, `product_feeds.php`, `ai_write.php`, `includes/workspace/ai.php`, `duplicate_products.php`.
- Three places print nothing for it: the heading of the catalogue detail page's pick list (`get_catalog_detail.php`, both branches), the packing list (`includes/fn/pack.php`, ": S") and the pick list (`includes/fn/pick_waves.php`).
- The sample catalogue's labels end in a colon ("Color:"), as the old layouts print the label before the pick list. `pack.php` cuts it; `pick_waves.php` prints "Color:: Green".
- Create and Edit Product Attribute, and the product screen's New Attribute dialog: no line says that Name is the panel's and Label the customer's, nor what 'No Thanks' Option means; the option boxes carry no placeholder.
- In the look at both widths, nothing to do: the list, the form, the Summary's counts, the delete confirm, the notices after Create, Save and Delete.

## Which rules hold?
- Architect (2026-12-02): "the label, or the name without one" is one function, and the three places that printed nothing follow it, as the designer's widgets already do. Nothing changes where a Label is given; Label stays optional.
- A reader that prints "Label: option" cuts the label's closing colon and spaces once, in that function's twin.

## PA1 (S): what does the step do?
- One pure helper in an `includes/fn/` module of the store gives an attribute's shown title from its label and name. Every reader of `product_attributes.label` that prints it calls the helper: the three above and the seven that repeat the rule. The catalogue detail page puts the title into `$attribute['label']`, so layouts and templates stay as they are. The API gives the stored label, as now.
- `pack.php` and `pick_waves.php` print "Title: option" from one function.
- The form (`includes/forms/product_attribute_form.php`) and the dialog (`pg_pb_render_attribute_modal()`, `product_builder.php`), the same words through `lang()`:
  - under Name: "Shown in the panel only."
  - under Label: "Shown to the customer on the product page. Left empty, the name is shown."
  - under the options: "Turn on 'No Thanks' Option for the choice that means none of the others, such as \"No gift wrap\". The shop offers it when a product of the group has no option of this attribute."
  - each option box: the placeholder "Option".
- Tests: the helper (a label, no label, spaces only, a closing colon); `tests/product_attribute_form_test.php` for the lines.
- Sandbox, 1440 and 375 px, light and dark: both screens and the dialog; a catalogue detail page of a group whose attribute has no label; a packing list and a pick list of such a product.
- Memory: `ui/product-attribute-shared-form.md`, `commerce/products-variant-model.md` (the one function), `commerce/pick-pack-waves.md`. The step's worker deletes this file.

Related: docs/memory/ui/product-attribute-shared-form.md, docs/memory/commerce/products-variant-model.md, docs/memory/commerce/product-attribute-options-save.md, docs/memory/commerce/pick-pack-waves.md
