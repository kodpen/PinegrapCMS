---
name: product-attribute-kinds-screens-panel
description: The panel screens of an attribute's kind and use: the Product Attributes list's columns, Create / Edit Product Attribute's cards, an option drawn small, the color field, what a save leaves alone
module: product_attribute_sample
---

## Which screens show a product attribute's kind and use?
- The Product Attributes list and Create / Edit Product Attribute (PR #21105). Every value, word, check and write is the model's (`product-attribute-kinds-model.md`); the form's script compares no literal: a part names its uses and kinds in `data-pg-attr-roles` / `-kinds`, printed by `pg_product_attribute_form_only()`.
- Without the columns (`pg_product_attribute_kinds_ready()` false) both screens draw as before kinds, with the mark's switch alone.

## Where is the form's code?
- `includes/forms/product_attribute_kind_cards.php`: the cards, a row's parts, what a post asks to change. `product_attribute_form.php` loads it inside its two screen functions, so the API does not.

## What does a save send?
- `pg_product_attribute_form_settings_posted()`: only what stands differently from `kinds_shown` (the settings the form was drawn with), so a form left open puts nothing back. What belongs to another use or kind than the posted one is not read.
- The mark goes with its use: `several` alone would make a quality a choice again.
- An option's colors or picture are read only when the posted kind shows them (`pg_product_attribute_form_kind_fields()`); the script sends all of them, so a refused form gives back what was typed.
- A picture is held against the picker's own condition for this person only when it is newly chosen; one that stays, in a folder they cannot open or deleted, is kept.

## Where does a refusal stand?
- At the field the model names (`pg_product_attribute_form_error()`), and in the box at the top as on every form. The options have one place, under their list.

## How does a view let go of its pictures?
- "Take its pictures off the products" stands under the refusal of leaving the use, with a question. `pg_product_attribute_pictures_take_off()` deletes the attribute's product rows that hold a picture, under the lock and only while it is a view. Products and files stay, and the form comes back as filled in.
- "{n} of {m} products have a picture": m counts the products with a picture by this attribute, not the shop's products.

## How is an option drawn small?
- `pg_product_attribute_sample($kind, $option, $unit)` and `pg_product_attribute_samples()` (the first five, then "+N") in `includes/fn/product_attribute_sample.php`, loaded with `require_once`; Edit Product draws an option's dot with it (`edit-product-attribute-kinds.md`). Look: `.pg-option-sample` (`design_examples.php`, "Option samples"). The shop's pages have their own styles.
- It decides by `pg_product_attribute_option_drawn()`: without its color or picture an option is a button with its label. The label is the dot's name for a screen reader.
- A caller blanks deleted pictures first, for all rows at once: `pg_product_rows_pictures_shown()`.
- Twin: `sample()` in `init_product_attribute_options()` (`backend.src.js`) draws what is being typed.

## Why is the color field two boxes?
- `pg_product_attribute_color_field()`: a browser's color box always holds a color and cannot say "none", so the text box is the field and is posted; the color box has no name and only writes into it.

## What does it cost?
- The list: 43 queries with 9 attributes and with 309 of 8 options each. Edit: 52 with 3 swatches, 51 with 63 (sandbox, 2026-12-25).

## Test?
- `tests/product_attribute_kind_form_test.php`.

Related: docs/memory/commerce/product-attribute-kinds-model.md, docs/memory/commerce/product-attribute-options-save.md, docs/memory/ui/look-design-examples-patterns.md
