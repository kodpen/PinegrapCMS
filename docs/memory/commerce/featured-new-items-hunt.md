---
name: featured-new-items-hunt
description: Bug hunts of Edit Featured & New Items and the site's marks: an empty New on Date, a catalog card's group, a product that is only a select group's choice; what read clean
module: featured_new_items
---

## What did an item without a New on Date do to a save?
- The save wrote `new_date = ''` for every changed item whose New on Date box was empty (featuring a product, clearing a date). The column is `DATE NOT NULL DEFAULT '0000-00-00'`; under strict mode (MariaDB's default too) MySQL refuses `''` and the save ended in "Query failed.".
- Now `pg_featured_new_date_value()` (`includes/fn/featured_new_items.php`) writes the zero date for an empty box and the box as YYYY-MM-DD otherwise (`data/date-column-empty-comparison.md`).

## Which group does a catalog card without a group take its marks from?
- A Catalog Listing or Catalog Item View widget with no product group set gives each product the category name, `__featured` and `__is_new` of one of its groups. It took the lowest group id even when that group was disabled or in the Recycle Bin (binning writes `enabled = 0`), so the card named a group nobody could open and showed its marks.
- Now `pg_sw_catalog_first_groups()` (`includes/fn/widgets_catalog.php`) takes the lowest id among the enabled groups, the lowest of all only when none is enabled.

## What did "Feature a product" say about a select group's choice?
- A product held only by select-type groups (a size or colour of "Office Chair") has no row: the list walks browse groups only, and a catalog page lists the select group, not its choices. Picking it said "This product is in no product group yet", which was false.
- Now the screen reads the product's groups and `pg_featured_new_product_choice_groups()` (`includes/fn/featured_new_items.php`) names the listed select groups: "This product is a choice of Office Chair. Feature that product group to show it." A product in no listed group keeps the old text (second hunt, 2026-12-18).

## What was left?
- A featured item under a disabled group is listed green in the Featured view and holds a place, though a catalog page skips the whole disabled subtree; only its group line names the group.

## What read clean?
- Gates: `validate_user()` + `validate_ecommerce_access()`, the token checked on the post; only the posted rows are saved (`pg_featured_new_item_posted()`).
- Featured Order boxes: 0-65535 checked on the server; the places list and the catalog both break a tie by name; a moved page keeps the numbers other pages hold.
- Catalog page (`get_featured_and_new_items()`): disabled products and groups (binned ones too) left out, a disabled group's subtree skipped, a product in two groups shown once, new from the New on Date on, compared with `date('Y-m-d')` in the site's zone (init.php sets it). No member-only or stock rule applies there; the browse list reads the same products.
- Error messages escape the item's name once; the Recycle Bin is left out of the screen's list.
- Second hunt: the save's change test and its writes (only posted rows, one UPDATE an item), the places renumbering on a later page, the classic catalog's top item and its Featured / New lists, the widgets' `__is_new` (30 days, `designer/widget-entity-fields.md`); the API writes no featured mark.

Tests: `tests/featured_new_items_test.php` (`test_featured_new_date_value`, `test_featured_new_product_choice_groups`), `tests/widget_entity_fields_test.php` (`test_widget_entity_fields_catalog_first_group`). Related: docs/memory/commerce/featured-new-items-catalog-and-save.md, docs/memory/ui/featured-new-items-paged.md
