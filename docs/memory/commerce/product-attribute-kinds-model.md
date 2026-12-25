---
name: product-attribute-kinds-model
description: The model of a product attribute's kind, use (choice, quality, view) and meaning: the functions of product_attribute_kinds.php, what is refused, an option's color, picture and amount
module: product_attribute_kinds, product_attribute_kinds_write
---

## Where are the kinds, uses and meanings held?
- `includes/fn/product_attribute_kinds.php` (lists and readers, on every page) and `product_attribute_kinds_write.php` (checks, refusals, writes, words: `require_once` by its callers): constants `PG_ATTRIBUTE_KIND_…`, `_ROLE_…`, `_VIEW_…`; `pg_product_attribute_kinds()`, `_roles()`, `_meanings()`, `_view_lists()`; `_words()` for a screen. No reader compares a literal.
- Columns (owner poll 519, step 11.0.391): `workflow/decisions-made-schema-116.md`. `pg_product_attribute_kinds_ready()` asks for `view_product`, added last. Without them: a `text` choice, or a quality where marked.

## What does a reader call?
- `pg_product_attribute_setting($id)`: kind, role, meaning, unit, view_list, view_product, several of one attribute; `pg_product_attribute_settings()` of all.
- `pg_product_attribute_role_ids($role)`; `pg_product_attribute_without_views($by_attribute)` for a filter.
- `pg_product_attribute_option_drawn($kind, $option)`: the kind an option is drawn as; a button where its color or picture is missing.
- An option row has `color`, `color2` (six hex digits in capitals, no `#`), `image_name` (a file), `amount` (kind `number` only).

## Which two questions are told apart?
- "Is this no shopper's choice?": `pg_product_attribute_several_ids()`, `_without_several()`, `_several_sql()`: every quality and view.
- "May a product hold several of its options?": `pg_product_attribute_hold_ids()`: the marked qualities, and views, which have a row for each picture. `pg_product_attribute_marked_ids()` is the mark alone, for the ticks and the switch.
- Which reader asks which: `product-attribute-several.md`.

## How is a setting changed?
- `pg_product_attribute_settings_save($id, $sent, $options, $write)`: lock, checks, write, then `$write` for the options. `_settings_plan()` is the same check before the write; `_settings_after()` what the fields come to (pure).
- `several` alone reads as before uses: true makes a choice a quality with the mark, false makes a marked quality a choice again. With `role=quality` false leaves a quality of one option. The mark with `choice` or `view` contradicts: 422.

## What is refused?
- A use other than `choice` on what tells members of a variant set apart, and `view` taken away while products hold pictures by it (the sentence says how many): 409 `attribute_in_use`. Send those products without it first.
- One option a product, while a product has two: 409.
- `number` with a label that is no number, `yesno` with two options: 422. Only a label the call adds or renames is held, unless the kind is new. The import keeps any label.
- A view of another kind than `text` or `button` (`pg_product_attribute_role_kinds()`): 422.

## How is a label read as a number?
- `pg_product_attribute_label_number()`, by the rule of a data table's number field (`designer/collection-number-as-typed.md`): "1,5" and "1.5" alike, Arabic digits too. "1.500" where the decimal mark is a comma has two readings and is refused; `amount` in the API says which.
- A label that did not change is not read again: a person whose language writes numbers another way would change its amount by saving.

## Who writes an option's fields?
- `pg_product_attribute_option_fields_write($option_id, $option, $kind)`, called by all four writers. It sets only what it is given.

## Who keeps a product's picture of an option (`products_attributes_xref.image_name`)?
- `pg_product_options_write()` keeps it for an option that stays; `pg_product_options_screen_write()` leaves a view's rows alone. Copies: `pg_product_option_picture_copy()`, not for an option chosen in its place.
- File rename and "Where used" know both `image_name` columns.

## Test?
- `tests/product_attribute_kinds_test.php`.

Related: docs/memory/commerce/product-attribute-several.md, docs/memory/plans/product-attribute-kinds-rules.md
