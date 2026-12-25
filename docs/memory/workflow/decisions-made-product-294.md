---
name: decisions-made-product-294
description: Decisions made, product part 294 (2026-12-23, architect): the base currency move in the ERP, member pages' links never nest a return address, the Workspace's folders stay out of the Recycle Bin
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-293.md`.

## What does a base currency move do in the ERP? (architect, 2026-12-23, after #18340)
- Before (tried on a sandbox): a document kept the old code at rate 1 and its base figures were read as the new base; a receipt of an old invoice posted a false exchange difference, or closed it one to one with foreign currency off.
- Architect (2026-12-23): every base figure and rate is re-expressed at the move's rate, also inside a closed period; no dated entry is written and the lock is not moved. The move switches the ERP's foreign currency on when the ERP holds rows in the old base. Rules: `erp/erp-base-currency-move.md`.

## May a member page's link carry a return address that carries another? (architect, 2026-12-23, #18343)
- Before (measured on a running 2026.11.0 site): the sign-in, forgot-password and registration pages gave each other their own address, with its whole query, as `send_to`. Every page made a longer address, the language switcher multiplied it, and crawlers walked a space with no end until the host's limits were reached.
- Member pages (sign in, forgot password, set password, registration, membership and registration entrance) hand on the `send_to` they came with; with none they add none.
- On every other page the return address of a sign-in, registration or sign-out link is the page's address without its own `send_to`: one shared function, the rule of `platform/form-list-send-to-nesting.md` (#14213).
- A member page asked with a `send_to` that points at a member page again answers 301 to the plain address with the innermost return address that is no member page, before the page is drawn, and never to another site. Panel addresses that nest without a member page are left.
- A test pins that a link made from any member page carries at most one `send_to`.

## May a folder of the Workspace go to the Recycle Bin? (architect, 2026-12-23, #18197)
- Before: a channel's, the notes' or the Workspace's own folder could be sent to the bin; a file posted later was filed in the folder in the bin and deleted for good with it.
- No: the Workspace folder, the notes folder, a living channel's folder (a direct message's and an assistant talk's too) and a living note's folder are refused by name on every door that bins or deletes a folder, as is a folder that holds one. The rule of the live theme (`ui/explorer-live-theme-refusal.md`). Their files can still be deleted.
- A folder already in the bin: the four finders never answer it, and a file being written restores it with the bin's own restore, so its number stays and a direct message's folder stays hidden. A failed restore refuses the file. A folder deleted for good is made anew, as before.
- No schema. Not chosen: leaving the folder deletable; a new folder with the old number kept in a column.

Related: docs/memory/erp/erp-base-currency-move.md, docs/memory/platform/form-list-send-to-nesting.md, docs/memory/ui/explorer-live-theme-refusal.md, docs/memory/platform/upload-folder-in-recycle-bin.md
