---
name: explorer-bulk-rename
description: File Manager Bulk Rename: the preview shows file and page names as the server stores them, which rows clash, the order a chain of names is sent in, and the toast naming what was refused
---

## What does the Bulk Rename preview show?
- The name the server will store, not the typed one, for files and pages. `bulkRenameStoredName()` returns the answer of `{type: 'explorer_rename', preview: 1, item_kind, names: [...]}`; folders, groups and products keep the typed name (their rename does not prepare it).
- `pg_explorer_rename_preview_names($names, $item_kind)` (`includes/explorer/handle_items.php`): a file name goes through `prepare_file_name()`, a page name through `pg_explorer_rename_page_name()` (blank or non-text stays blank, at most 500). It writes nothing and runs before any id check, behind the same session and token gate. `pg_page_cache_panel_dirties()` treats a preview as clean.

## How is it asked and when may Apply run?
- `bulkRenameRefresh()` asks for the names not yet known 250 ms after typing pauses, one request per kind; answers are kept per kind and typed name (`bulkRenameStored`). While a row is pending Apply is disabled and the list has `aria-busy="true"`. A failed answer shows a toast and is not re-asked until the next change.
- `runBulkRename()` sends the typed name (the server keeps its refusals and prepares it again) and counts or undoes a row only when the answered name differs from the old one.

## Which rows clash?
- `bulkRenameKey(item, name)` compares as the server's utf8mb4_unicode_ci does: case and accents do not count, İ is i, ß is ss, but the dotless ı is a letter of its own. Files and pages are compared across the site, folders inside their parent, catalog kinds within their kind.
- A row whose stored name equals its current one says so and is left out; it never clashes.
- A name held by something outside the selection is still refused by the server per row.

## In which order are the renames sent?
- `bulkRenameOrder(plan)`: a name another selected row holds is sent after that row has let go of it, so photo-1, photo-2 to photo-2, photo-3 works. Rows that swap names in a circle can never be sent; they show "another selected item has this name" (`row.held`) and Apply stays off.

## What does the toast say when some are refused?
- `bulkRenameRefusals()`: each refused item by name with its reason, the first three, then "+N".

## Why?
- The preview once drew typed names ("Ürün photo.jpg", stored "Urun_photo.jpg"), for pages until #17561. #17561 also: IMG_1 and img_1 passed the preview and one was refused; numbering a series one up was refused at its first item; the toast of a partial run did not say which items were left.

Related: docs/memory/ui/explorer-upload-copy-rename-hunt.md, docs/memory/ui/explorer-locale-order.md, docs/memory/ui/name-length-refusal.md
