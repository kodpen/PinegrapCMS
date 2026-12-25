---
name: product-page-screens-hunt
description: Bug hunt of the Product, Product group and Page screens after the second ease round (#15292): refused group save keeps what was typed, Chosen count, product search by name; what read clean
---

## What was hunted?
- Edit Product, Create and Edit Product Group (Chosen drag order, the picker's product kind), Create and Edit Page, Edit Featured & New Items' Featured places, on the sandbox at 1,440 and 390 px, light and dark: a refused save, a row of every kind, the longest name.

## What did a refused product group save lose, and what keeps it now?
- Before: neither screen called `add_fields_to_session()`, so every refusal (blank name, parent required, a parent inside itself, the variant set refusal) came back with the stored group: typed fields, ticks and dragged places gone; Create came back empty.
- Now each refusal stores the post first. `pg_product_group_form_posted()`, `pg_product_group_form_redraw_values()` (text fields, display type, Enabled, parent) and `pg_product_group_form_redraw_members()` / `pg_product_group_form_redraw_item()` (ticked ids, posted order boxes) draw it; a product ticked that was not in the group is read by id and drawn ticked.
- Edit draws the pictures and the Attributes block as posted too (`pg_product_group_form_redraw_attributes()`, `commerce/product-group-opened-earlier.md`); Create does not redraw its pictures. `listed_product_ids` stays the stored members, so the next save rewrites the same rows.

## What did the Chosen count show?
- The ticked products only: a group holding 13 child groups read "Chosen 0" while Chosen listed 13 rows. It counts the chosen rows now, child groups included; the tags still list products only.

## Why did a search for the product name find nothing?
- A product's `name` is its ID / SKU; the Product screen labels `short_description` "Product Name". The picker's product search and the card's filter read `name` only, so "Leather Pen Case" was not found by "pen". Both read either column now.

## What read clean?
- Product group: Chosen keyboard move and renumbering, a product ticked in All joins Chosen at its place, Load More dedupe, search past the preloaded rows, phone layout with a 80-character name (no sideways page scroll).
- Edit Product: a blank SKU is refused in the browser with typed values kept.
- Page: type groups swap with the type (Shopping Cart, Express Order, Login, Standard), the type line, a refused Create (name in use) keeps Express Order and its groups.
- Featured places: arrow keys renumber 1 to 5 on a phone.

Tests: `tests/product_group_refused_save_test.php`, `tests/picker_product_name_search_test.php`. Related: docs/memory/ui/product-group-ease-round.md, docs/memory/ui/picker-product-kind.md, docs/memory/ui/chosen-list-drag-order.md, docs/memory/ui/page-form-refused-save.md
