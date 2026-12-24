---
name: product-attribute-several
description: The mark "A product can have several of these" on a product attribute (product_attributes.several): what it is for, which selectors leave a marked attribute out, what is refused
---

## What is the mark for?
- A quality of the product (the models a part fits, what it is made of), never a shopper's choice (#19415).

## Who reads which attributes are marked?
- `pg_product_attribute_several_ids()` alone names them; on a site without the column it names none.

Related: docs/memory/commerce/products-variant-model.md, docs/memory/commerce/product-attribute-title.md
