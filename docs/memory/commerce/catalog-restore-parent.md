---
name: catalog-restore-parent
description: Where a product group restored from the Catalog Manager's Recycle Bin goes: its parent, or the root group when the parent is gone or in the bin; the bin's list and the answer say it from one function
---

## Where does a restored product group go?
- `pg_catalog_restore_target()` (`includes/explorer/catalog.php`, pure over the two halves of `pg_catalog_group_map()`): under its parent, else under the root group with reason `gone` (the parent's row does not exist) or `binned` (the parent, or a group above it, is in the bin; `binned_id` names that one). The File Manager's rule for a folder ([[explorer-restore-notes]]).
- A group whose own `parent_id` is 0 stays at the top; with no root group nothing is moved.

## What if the parent is restored in the same request?
- It counts as live: the handler collects every group the request brings back (`$restoring`) before it places the first one, so the order the items were sent in does not matter.

## What do the screens say?
- The bin's list (`bin_entries[…].origin_name`, drawn by the countdown badge's tooltip; the catalogue's details panel has no bin rows): the group it goes under, or "Shop (its parent group Office Supplies is in the Recycle Bin)" / "Shop (its parent group is gone)". A product names none: it keeps its groups.
- The restore's `message`: the count, then per moved group "Office Chair was put under Shop: its parent group Office Supplies is in the Recycle Bin." Plain text, names raw (the toast uses `textContent`).
- The list shows only the tops of the binned subtrees, so a group whose direct parent is binned is not in it; the reason `binned` shows there for a group below a live one that sits under a binned one. The restore still meets a binned parent from a second tab, or from Undo of a Delete.

## Which symptom did it fix?
- #18203: a group restored while its parent was in the bin came back live under it, in neither the catalogue tree nor the bin; the parent deleted for good left it with the `parent_id` of a group that was gone.

## Does the Site API restore a product group?
- No, it has no such route; a new one asks `pg_catalog_restore_target()` too.

Tests: `tests/catalog_restore_parent_test.php`.

Related: docs/memory/commerce/catalog-restore-announced.md, docs/memory/commerce/api-catalog-recycle-bin.md
