---
name: decisions-made-schema-116
description: Decisions made, schema part 116 (2026-12-25, owner poll 519): columns for a product attribute's kind, use and meaning, its options' color, picture and amount, and a product's pictures
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-115.md`.

## Which columns does an attribute's kind and use get? (owner, 2026-12-25, agent channel poll 519, message 8165)
- Before: an option was a word in a list, what it means was known to nobody outside the shop, and a product's pictures had no order and no alt text. Owner: "Evet, hepsi". No new table.
- `product_attributes`: `kind` VARCHAR(16) 'text', `role` VARCHAR(16) 'choice', `meaning` VARCHAR(24) '', `unit` VARCHAR(16) '', `view_list` VARCHAR(8) 'switch', `view_product` TINYINT UNSIGNED 1.
- `product_attribute_options`: `color`, `color2` CHAR(6) ASCII '', `image_name` VARCHAR(255) '', `amount` DECIMAL(15,4) 0.
- `products_attributes_xref`: `image_name` VARCHAR(255) ''.
- All NOT NULL, in step 11.0.387. Its data part gives an attribute with `several = 1` the role `quality`; every other stays a choice, so no running shop changes. `several` stays.
- Read by `commerce/product-attribute-kinds-model.md`; the screens and shop pages follow in the steps of `plans/product-attribute-kinds-steps.md`.
- Approved with them and added by a step of their own, AK10: `products_images_xref` `id`, `sort_order` SMALLINT UNSIGNED 0, `alt` VARCHAR(255) '' and the key (`product`, `sort_order`); `products.image_alt` VARCHAR(255) ''.
