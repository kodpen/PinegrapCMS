---
name: product-attribute-several-options
description: Plan (owner 2026-12-24, poll 442): an attribute marked "A product can have several of these" (a part that fits thirty machines, #19415), kept out of every selector; steps MO1-MO4
priority: 6
---

## What is it for?
- A gasket fits thirty machines, but Edit Product keeps one option an attribute, so the filter shows it under one model (#19415).
- Owner (2026-12-24, poll 436): "Bu seçenek varyant seçimini etkiler mi mantıken uygunmu degerlendir tekrar sor". Owner (2026-12-24, poll 442): "İşaret eklensin, plan olarak".
- An attribute gets the mark "A product can have several of these": a quality of the product (fits, made of), never a shopper's choice.

## What holds for every step?
- The mark is one column, `product_attributes.several` TINYINT(3) UNSIGNED NOT NULL DEFAULT 0, added by a migration step of the open version with the idempotent helpers; 0 for every attribute that exists. Nothing else is stored: `products_attributes_xref` has no unique key and holds several rows of one attribute already.
- A marked attribute is in no selector and is no axis. The classic product page builds its selectors from every attribute of the group's products (`get_catalog_detail.php`), and a variant set tells its members apart by one option an axis (`pg_variant_set_combination()`): both leave marked attributes out, through one function that names them, never a copy of the condition.
- The mark is refused only where the attribute alone tells apart two products a shopper picks between; the sentence names the set or group. `product_groups_attributes_xref` holds a group's attribute order, not its axes: a marked one's rows leave it.
- Taking the mark off is refused while a product holds two options of it.
- An unmarked attribute works as today; no running shop changes.
- The API's existing fields keep their shape: a product's `attributes` is a list of rows already, a marked attribute gives several rows of one `attribute_id`.
- Every reader below is changed with a test that holds a product with three options of a marked attribute beside one with a plain attribute.

## Which steps? (claim as `[plan:product-attribute-several-options] MO1 — …`)
The plan's holder marks lines `free`; a line without the word waits.

- MO1 (M) `free` The column, the mark on the attribute form with its refusals, the function that names marked attributes, and the selectors: the classic product page, the designer's catalogue detail widget (`widgets_catalog.php`) and the variant set checks (`variant_set_members.php`) leave them out. Tests first for the refusals and the exclusion. The step is rerun twice on a dev database.
- MO2 (M) after MO1: Edit Product offers ticks for a marked attribute and saves several rows (`pg_pb_update_product()`, `pg_pb_product_attribute_rows()`); Duplicate copies them; the product page prints "Label: A, B, C" under the plain attributes; the product lists' filter matches a product by any of its options (`pg_sw_list_product_read()`). Screen check: Edit Product, the product page, a filtered list.
- MO3 (M) after MO2: what goes out. The API takes and gives several rows of a marked attribute and refuses a second option of an unmarked one (`api/resources/products.php`, `product_groups.php`, the schema's texts). Feeds join the options in one value. A marketplace listing never sends a marked attribute as a variant attribute, its values only where the marketplace takes several (`mp_listing_attributes()`). Pack and pick sheets, the assistant's facts and Product reach print the joined list.
- MO4 (S) after all, by the architect: `commerce/product-attribute-several.md` written, `products-variant-model.md` given its line, this file deleted.

## What is left out?
- No price, stock or picture by a marked attribute's option: those belong to variants.
- No link from an option to a product; product import keeps one option an attribute.

Related: docs/memory/commerce/products-variant-model.md, docs/memory/commerce/product-screen-save-checks.md, docs/memory/commerce/variant-set-api-rows.md
