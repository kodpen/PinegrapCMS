---
name: upload-folder-in-recycle-bin
description: Where chat, product and API uploads (POST /files) go when their folder is in the Recycle Bin or deleted: pg_default_upload_folder(), "Private uploads", the API's 422
module: seo
---

## What was the symptom?
- Chat, product and API uploads were filed in their settings' folder also while it lay in the Recycle Bin, and were deleted for good when the bin was emptied (#17970, PR #18194).

## Where does a file go now?
- `pg_default_upload_folder($setting)` (`includes/fn/seo.php`) serves `chat_upload_folder_id`, `product_upload_folder_id` and `api_upload_folder_id`; the pick is `pg_upload_folder_live()` (pure).
- A folder outside the bin: that folder. None chosen, or a deleted one: the top folder.
- A folder in the bin, itself or by a folder above it: the top folder when that is not more open than the folder was; else the first folder outside the bin on the way it was deleted from (`recycle_bin.original_parent_id`), under the same condition; else the private "Private uploads" folder under the top folder.
- So with a public top folder, uploads of a public folder go to the top folder and those of a private one to "Private uploads".

## What is "not more open"?
- The order is private, membership, registration, guest, public. A folder in the bin keeps its own type; one that inherits has the type of the place it came from. A type that cannot be told counts as private.
- `get_access_control_type()` answers private for every folder in the bin, so it cannot be asked here.

## How is "Private uploads" made?
- `pg_private_uploads_folder_id()`, on first use, named in the site's own language (`pg_log_lang()`), not the visitor's, so there is one. A folder of that name that is not private, or is in the bin, is not taken.
- Create and Edit Product read the setting to preselect "Upload to", so opening the form can make the folder too.

## What is left as it was?
- A deleted folder's type is gone with its row, so its uploads go to the top folder whatever it was: product pictures and a visitor's chat pictures must be readable. After the bin with a private folder is emptied, later uploads therefore go to the top folder until another folder is chosen.
- The stored number is never rewritten: a restored folder takes uploads again; files filed elsewhere meanwhile stay there.

## What does the API answer?
- `POST /files` with `form_id` and `field`: 422 on `field`, "A folder in the recycle bin cannot be used here.", when that field's upload folder is in the bin, before the file is read and in a dry run. The other endpoints refuse a folder argument the same way (`api_folder_destination_or_fail()`).
- `POST /files` without a field falls back as above. With `form_id` alone, `api_form_picture_folder()` skips folders in the bin. No API route moves a file to a folder; `DELETE /files/{id}` files it in the bin on purpose.

## What does it cost?
- The folders come from `pg_folder_access_tree()`, read once per request, in place of the count query; `recycle_bin` is read only for a folder in the bin.

## Which writers are elsewhere?
- Custom, product and juror forms: PR #18141. The Workspace's channel and note folders are never deleted, and one in the bin is taken out for a new file: `workspace/workspace-folders-kept-from-bin.md`. A record's picture from an assistant's talk goes to "Products" (`workspace/assistant-picture-card.md`).

Tests: `tests/upload_folder_recycle_bin_test.php`.
