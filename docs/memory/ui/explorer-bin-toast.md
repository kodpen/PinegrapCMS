---
name: explorer-bin-toast
description: File and Catalog Manager Delete toasts count what the server moved to the bin and show its refusal reasons
---

## What does the Undo toast after a Delete count?
- What the server moved, not the selection: `binToast()` in `view_folders.php` reads `response.binned` (File Manager, `explorer_recycle_delete`) or `response.count` (Catalog Manager, `explorer_catalog_recycle`). Before, all three Delete paths counted `items.length`/`payload.length`, so a refused folder or bundle component read as moved.

## Where do the refusal reasons go?
- File Manager: a `partial` answer keeps the Undo toast and adds `response.message` (only the reasons) as a danger toast.
- Catalog Manager: when `response.skipped > 0`, `response.message` (built by `pg_explorer_catalog_recycle_message()`: the count, then the reasons) becomes the Undo toast text.

## Does Undo restore only the moved rows?
- File Manager: yes, `response.binned_items` through `binnedItems()` (#18597). An item that lay in the bin already was put there by somebody else; an Undo over the whole selection would have brought it back.
- Catalog Manager: the Undo entry still lists the whole selection; the catalog restore checks `recycled = '1'` (#4016).
- Items that were gone are told in the danger toast; with nothing moved there is no Undo and the list is read again.

Related: docs/memory/ui/explorer-keyboard.md, tests/explorer_bin_toast_test.php
