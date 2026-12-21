---
name: product-group-screen-hunt
description: Bug hunt of the Product group screen (#17257): a long ID widening the products table, Edit's refused name not marked, Create's notice running markup; what read clean, what was left
---

## What was hunted?
- Create and Edit Product Group on the sandbox at 1,440 and 390 px, light and dark: an empty group, a group of 177 products, the root group with 16 child groups, a 100-character ID with no space and a 100-character group name, products of every selection type (checkbox, quantity, donation, autoselect, recurring, gift card, disabled), a refused save on both screens, a Select display type.

## Why did a long ID push the columns out of view?
- The Name and Short Description cells of `pg_product_group_form_row()` broke only at spaces: an ID / SKU of 100 characters with none set the column to its whole width, the table grew to 2,580 px at 1,440 and Short Description, Price and Sorting sat behind a sideways scroll.
- Both cells take Bootstrap's `text-break` now: the table fits the card at 1,440; at 390 it still scrolls sideways as drawn (`look-embedded-table.md`). Test: `tests/look_embedded_table_test.php`.

## Why was Edit's refused name not marked?
- Edit drew the name as a plain input, so a save refused for a blank or too long name showed "Name is required." in the alert only: no red frame and no message under the field, while Create's liveform field had both.
- The name is the liveform field on both screens (`output_field()` with the stored name as `value`; Edit calls `remove_form()` once drawn, so an open shows the stored name). Edit's message is "Product Group Name is required.", as Create's. Test: `tests/product_group_refused_save_test.php`.

## Why did a group name run as markup?
- Create's notice "The product group, {var:1}, was added." took `$_POST['name']` as it was; a notice is HTML (`core/message-carried-values.md`), so a name such as `<img src=x onerror=…>` ran in the Catalog Manager's toast after the save. It goes in through `h()` now. Test: `tests/message_values_commerce_test.php`.

## What read clean?
- Chosen: the count with child groups, the arrow keys and a mouse drag on the grip, the place saved and drawn again after a reload; the empty state of an empty group; All after Chosen.
- Search: a product past the loaded rows found through the picker and added once; "no product matches" line; clearing it brings Load More back; Load More after a search adds no row twice.
- A refused save keeps the typed short description and the ticks; a successful Edit and Create save the name, display type, parent and the dragged order.
- Escaping: a group name and a short description holding markup on Edit, Duplicate and the Catalog Manager list.
- No PHP notice or console error on either screen in any state.

## What was left?
- Create returns to the Catalog Manager's top level, not the parent chosen, so a group made inside another group is not in the list it lands on.
- Sorting a column in Chosen and then dragging renumbers the whole group in the sorted order (the place column showed the stored order until the drag).

Related: docs/memory/ui/product-page-screens-hunt.md, docs/memory/commerce/product-groups-hunt.md, docs/memory/ui/look-embedded-table.md
