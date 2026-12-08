---
name: bug-hunt-areas-picker
description: Bug hunt of the picker (2026-12-08): resolve no longer answers files in no folder (ERP PDFs) nor a channel kind's closed folders; what read clean, what was left
module: picker
---

## What was read?
- `includes/fn/picker.php` and `includes/fn/picker_all.php` whole, the door `picker.php`, `assets/js/pg_picker.js` (Recent, pick rules, the field, requests), `ws_library_file()` and `ws_library_closed_tops()` in `includes/workspace/library.php`, `get_folders_that_user_has_access_to()`, `no_acl_check()`.

## What was fixed?
- Resolve read a stored id or name among every file, folder 0 too, so a Manager or Designer got an ERP document's PDF (invoice, waybill, e-document) with its name, size and address by its id, in Recently used or a field. `pg_picker_resolve_files_where()` adds `folder > 0`, as the lists have it since #13335: such a value is `missing`.
- Resolve checked only the Recycle Bin, so a file moved into the Workspace folder or an archived folder after it was picked stayed choosable in the Workspace's "From the file manager" Recently used, and the channel refused it on send. `pg_picker_value_visible()` makes a folder the kind closes `hidden`.
- PR: the `[iş] Bug hunt — picker` PR of `fix/bug-hunt-picker`.

## What read clean?
- The door's order: JSON 403 without a session, request check, role verdict (role 3 needs edit rights), channel membership, then POST + token for upload, session lock released after.
- Lists, search, All, tree counts and the All total all build on `pg_picker_where_for()`: bin, channel closed folders, a User's folders, public and type rules. The All cursor is checked for shape and its values escaped; sort names are a fixed list.
- Upload: verdict re-checked on the server (folder rights, public folder, type), one file per request.
- Short links only for roles 0-2. The script builds no HTML from server text; marked items cannot be picked by click, keys, range or Ctrl+A.

## What was left, and why?
- A panel team chat attachment in a normal folder is listed by the picker as by the File Manager; the Workspace refuses it on send (`ws_library_file()`). Not marked in the list: that needs `pg_chat_attachment_refused_ids()` per page, a change beyond this hunt.
- Resolve does not apply `pg_picture_tr_hidden_sql()` (a language's picture of a Design Canvas file); not an access fault, the file is the user's to see.
