---
name: records-restored-from-bin-hunt
description: Bug hunt (2026-12-22, #18188) of what a record gets back from a Recycle Bin: rights on a folder, a design restored twice, a drag out, a file's own name; what read clean, what was left
---

## Does a user keep the rights on a folder while it is in the bin?
- Yes. `pg_user_form_save_access()` (`includes/forms/user_form.php`) leaves the `aclfolder` rows of the bin and what is in it alone (`pg_user_form_written_folders()`): the folder trees of Edit User do not list them, so the form says nothing about them.
- Symptom before: any save of Edit User while a folder was in the bin wrote "no rights" for it. The folder came back without the access the user had, a bought access and its expiration date included.
- A form opened while the folder was in the bin and saved after its restore: the hidden field `folders_shown` names the folders the form could show, and the save leaves the others' rights alone (`pg_user_form_unshown_folders()`, #22687). Before, the restored folder lost them.

## What happens when two people restore a design at once?
- It comes back once. `pg_recycle_restore_style()` takes a lock per style and reads the record again under it; the one who waited answers with the style the first brought back. The writes are in `pg_recycle_restore_style_write()`.
- Symptom before: a second style "Name[1]", and the pages moved to that copy.

## What does a drag out of the bin restore?
- What Restore does: the name, the binned design of the page or of the pages in the folder (`pg_recycle_bring_styles($kind, $id, $user)`, `includes/explorer/recycle_pages_styles.php`), and the sentence that a page was the home page. A manager reads which page came back without its style.
- Symptom before: the page came out without its design, and nothing said so.

## Which name does a restored file get?
- Its own while it is free, also one stored before names were kept to plain characters ("Rapor Şubat.pdf"): `pg_recycle_restored_file_name()`. Taken: the plain form, numbered when that is taken too.
- Symptom before: it came back as "Rapor_Subat.pdf", said to be taken, and links to it broke.

## What was clean?
- Run on a sandbox, tables compared before and after: a custom form page, a file, a folder with pages, a product group with a subgroup, a product, a page whose address a short link took; a Workspace task with a sub-task and a blocker, a Data table and a row with a row link, a second restore of the task and the row.
- Edit Product Group, Edit Product, Edit Offer and the Site API keep the links of a binned product or group on a save. A SKU or address of a binned product stays taken.
- Calendar events, contacts, submitted forms and notes have no bin: their delete is final. A deleted flow or saved flow template is marked `binned` and has no restore.

## What was left?
- #18202: a restored product or group is told to no webhook and to no `updated_since`.
- #18203: a product group restored while its parent is in the bin is in no list.
- #18206: the Undo of a drag out says "undone" and does nothing.
- Read only: a restored file the disk refuses to rename keeps its `pgbin_` name after its record is gone. A variant restored after another with the same options was made gives the set two of them.

Tests: `tests/user_form_test.php`, `tests/recycle_bin_restore_hunt_test.php`, `tests/recycle_bin_names_test.php`, `tests/explorer_handle_items_test.php`.
Related: docs/memory/core/explorer-restore-notes.md, docs/memory/core/deleted-record-pointers-hunt.md
