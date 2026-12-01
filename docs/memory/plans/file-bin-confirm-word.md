---
name: file-bin-confirm-word
description: Plan (owner 2026-12-01): moving plain files to the File Manager's Recycle Bin asks with a button only; the typed word stays for folders, pages and the rest; one step, BW1
priority: 6
---

## What is asked?
- The File Manager's "Move to Recycle Bin" asks the person to type the word "CONFIRM" for any selection, a single document included (`openDeleteSelectionModal()`, `view_folders.php`), though the move can be taken back with the notice's "Undo" and from the bin.
- Owner (2026-12-01, agent channel poll 15): "Evet, dosyada yalnız düğme". Decision: `workflow/decisions-made-product-135.md`.

## Which rule holds after it?
- A move to the Recycle Bin of a selection that holds files only (kind `file`, not a short link) is confirmed by the window's button alone: the count badge, the sentence, "Cancel" and "Move to Recycle Bin".
- The typed word stays whenever the selection holds a folder, a page, a short link, a product or a product group, and for a delete that does not pass through the bin. Emptying the Recycle Bin keeps asking without the word, as today.

## Which steps?
- BW1 (S) the File Manager's delete window: no typed word for a files-only move to the Recycle Bin. After FU2 of `first-use-dead-ends.md` has landed (both change `view_folders.php`). Opened on a sandbox.

## BW1: what does it do?
- One pure decision in the script, `needsWord(selected, mode)`, read where the box is drawn, where the button is enabled and where the answer is checked, so the three never disagree.
- Without the box the confirm button is enabled at once and takes the focus; Return confirms, Esc cancels.
- The server's checks and the notice with "Undo" are not changed.
- Met on the same window: its texts and buttons follow the look's confirm (`ui/look-sheet-dialogs.md`), the button names the act.

## BW1: tests and screen check
- The decision by mode and by each kind alone and mixed (a file with a folder, a file with a short link), in the test file of the File Manager's script parts or a new one.
- Sandbox: one file, several files, a file with a folder, a page, a short link, a product in the Catalog Manager, the bin emptied; "Undo" after a move; keyboard only; 1,440 and 390 px, light and dark.
- Memory: a file under `ui/` for the rule.

## Close-out
- The architect deletes this file once BW1 has landed.

Related: docs/memory/workflow/decisions-made-product-135.md, docs/memory/ui/look-sheet-dialogs.md
