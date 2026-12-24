---
name: catalogue-reorganised-hunt
description: Bug hunt along one path: a shop renames, moves, merges and takes off product groups before the season (2026-12-24, #19326); featured marks, Undo, marketplace prices, webhooks, the save notice
module: product_group_changes
---

## What does saving or creating a product say?
- A sentence of its own that names the product by its short description, the name the operator typed: "Product saved: Wall Clock" (`pg_product_saved_notice()`, `includes/fn/product_list.php`). The SKU stands in only when the product has no short description.
- The Site Log keeps its own line, "product (PGS-2003) was updated". A log line is never passed to `add_notice()`.

## What does a row of products_groups_xref hold besides the link?
- The product's place in the group, its featured mark, the featured order and the New on Date. Deleting a row and inserting it again loses all but what the insert names.
- Edit Product Group deleted and inserted every listed row, so any save cleared the marks of Edit Featured & New Items. Now a product that stays has only its `sort_order` updated; only an unticked one is deleted (`pg_product_group_form_member_changes()`).
- Undo of a product moved in the Catalog Manager put it at the end of the old group without its marks. The Undo step now carries the old row in the item's `listing`, read back by `pg_explorer_catalog_paste_listing()`. A product moved by hand still starts at the end of the new group, unmarked.

## What follows a change of a group in the panel?
- The marketplaces: a category's price rule is found by walking up from the product's groups, so a product put in or taken out, and every product under a group that moved, is queued again (`pg_product_groups_moved_prices()`, `pg_marketplace_products_changed()`). Before, the old price stayed on the marketplace until something else changed the product.
- Integrations: `pg_product_groups_changed()` moves the timestamp (`updated_since`) and announces `product_group.updated`. Called by the Catalog Manager's move, rename and Remove from group, its bulk change, and Edit Product Group.
- The Site Log names a move (group and new parent), a rename (old and new name) and each group whose products changed.
- The search pages' tag clouds: the bulk change of group rebuilds them too, as a move does.

## Which small faults were fixed on the way?
- A refused save of Edit Product Group lost `send_to`: Cancel and the next Save led to the wrong list.
- The marketplace price rules (Pricing tab) offered categories in the Recycle Bin. One a rule already names stays, marked "In the Recycle Bin", because the rule still prices the products listed there.

## What was read clean?
- On a sandbox: the storefront lists a moved group under its new parent, a binned group's address answers 410 and it leaves the listings, a renamed group keeps its address, site search finds the products after a move.

## What was left as it is?
- A moved group keeps its sort number, so it stands among the new siblings wherever that number falls, as a copied one does.
- The Edit Product Group form writes the parent it was opened with: a group moved meanwhile in another tab goes back.

Related: docs/memory/commerce/product-groups-hunt.md, docs/memory/commerce/product-group-edit-checks.md, docs/memory/commerce/catalog-restore-announced.md
