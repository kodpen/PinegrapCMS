---
name: product-attribute-kinds-rules
description: Rules every step of the plan product-attribute-kinds keeps: the columns of poll 519, what a kind, a use and a meaning may change, one reader, what is refused
priority: 6
---

## Which columns? (owner, 2026-12-25, agent channel poll 519, message 8165: "Evet, hepsi")
- `product_attributes`: `kind` VARCHAR(16) 'text', `role` VARCHAR(16) 'choice', `meaning` VARCHAR(24) '', `unit` VARCHAR(16) '', `view_list` VARCHAR(8) 'switch', `view_product` TINYINT UNSIGNED 1. All NOT NULL.
- `product_attribute_options`: `color` and `color2` CHAR(6) '' (six hex digits, ASCII), `image_name` VARCHAR(255) '', `amount` DECIMAL(15,4) 0.
- `products_attributes_xref`: `image_name` VARCHAR(255) '': the picture of this product that shows this option.
- Pictures: `products_images_xref` gets `id` (the primary key), `sort_order` SMALLINT UNSIGNED 0, `alt` VARCHAR(255) '' and the key (`product`, `sort_order`); `products.image_alt` VARCHAR(255) ''.
- `several` stays. The data step gives every attribute with `several = 1` the role `quality`; the rest stay `choice` and `text`: no running shop changes.
- The values are held in code, in `includes/fn/product_attribute_kinds.php`: kinds `text`, `color`, `swatch`, `button`, `number`, `yesno`; roles `choice`, `quality`, `view`; `view_list` `switch`, `hover`, `off`. No reader compares a literal.

## What may a kind change?
- Only how options are drawn and typed. Never which product a choice leads to, a price, or a stock.
- An option without the thing its kind needs (a colour without a colour, a swatch without a picture) is drawn as a button with its label, never as an empty dot.
- A colour is six hex digits; a second colour draws the dot in two halves. A swatch picture is a file from Files; file rename and file usage know the column.

## What does a use change?
- `choice`: as today.
- `quality`: in no selector and no axis of a variant set. The mark "A product can have several of these" is offered only here.
- `view`: in no selector, no axis, no filter. For each option a product has a picture of, it holds one row with that picture in `image_name`; the picture is one of the product's own.
- Which attributes are no shopper's choice is answered by the function that names the marked ones today (`pg_product_attribute_several_ids()` and its family in `product_attribute_several.php`), widened; no reader gets a second condition.

## What is refused?
- A use other than `choice` on an attribute that tells two members of a variant set apart: the refusal of the mark today, with its sentence naming the sets, under the same lock.
- A kind `number` while an option's label is no number; `yesno` on an attribute with more than one option.
- Taking the use `view` from an attribute while products hold pictures by it: the sentence names how many, and offers to take them off.

## Which writers and readers are there?
- Options are written by four paths: `add_`/`edit_product_attribute.php`, `product_attribute_action.php`, `product_attribute_write.php` (the API and the Workspace), `includes/import/write_product.php`. The new fields go through one function all four call.
- A product's gallery rows are written by five (`pg_pb_create_product()`, `pg_pb_update_product()`, `product_parts.php`, `duplicate_product()`, `duplicate_products.php`) and read past `pg_product_more_images()` in ten places. The pictures step gives them one writer and one ordered reader first, then adds the columns.
- Every copy that names columns carries the new ones: both duplicates, a group's copy, the set's writers.

## What holds without sight or a mouse?
- A group of dots or buttons is a radio group: one tab stop, arrows move, the option's label is its name. The chosen one is told by a ring and `aria-checked`, never by colour alone.

## What is tested?
- Each reader with the three uses side by side; each refusal; the schema step rerun.

Related: docs/memory/plans/product-attribute-kinds.md, docs/memory/commerce/product-attribute-several.md, docs/memory/commerce/product-attribute-options-save.md
