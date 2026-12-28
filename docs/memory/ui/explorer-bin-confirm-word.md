---
name: explorer-bin-confirm-word
description: File Manager delete window: a files-only move to the Recycle Bin asks with the button alone; the typed word stays for the rest (needsWord())
---

## When does the delete window ask for the typed word?
- `needsWord(selected, mode)` in `view_folders.php` decides it; the box, the button's enabled state and the answer's check (`runSelectionDelete()`) all read it.
- Mode `bin` with only files (kind `file`, no `short_link`): no box, the button "Move to Recycle Bin" is enabled at once and takes the focus; Return confirms, Esc cancels.
- Mode `bin` with a folder, a page, a short link, a product or a product group in the selection: the word stays. Mode `hard` (no bin schema, no bin for short links): the word stays.
- Mode `purge` (deleting for good from the Recycle Bin): no word, as before.
- Owner (2026-12-01): "Evet, dosyada yalnız düğme" (`workflow/decisions-made-product-135.md`).

## Which deletes open the window at all?
- `deleteSelection()` moves a single file or page, or an empty folder, straight to the bin with the "Undo" notice; the window opens for several items, a non-empty folder among them, or a page a live flow sends as an e-mail (`platform/page-delete-names-flows.md`). A lone non-empty folder asks for its own name (`openDeleteFolderModal()`).
- Emptying the whole bin is the browser's short question (`emptyRecycleBin()`), no word; it names the live flows that send a page of the bin.

## What did not change?
- The server's checks (`explorer_recycle_delete`, `explorer_hard_delete`) and the bin notice with "Undo".

## How is it tested?
- `tests/explorer_bin_confirm_word_test.php` runs `needsWord()` under node by mode and kind, alone and mixed, and pins the three places that read it.
