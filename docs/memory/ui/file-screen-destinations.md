---
name: file-screen-destinations
description: Where Upload Design Files goes after the back arrow and a finished upload; the encoded send_to of the design file links; the blank-name refusal of the file renames
---

## Which links encode send_to and the file name?
- The Artifact Canvas button of All Design Files escapes the file name; its name link opens the file window (`view_folders.php?file=N&window=1`) with no `send_to`. A view change gives `?filter=default&filter=my_photos`; unencoded, PHP read `send_to` up to the first `&` and Back landed on the old view, and a legacy name with `&`, `+` or `#` opened the wrong file. Pinned by `tests/file_list_links_encoding_test.php`.

## Where do the arrow and the breadcrumb go?
- Upload Design Files: the arrow is `pg_send_to_url(<list>)`, the crumb `pg_send_to_list_url(<list>)` (it was the bare list, so Cancel dropped the filter). Upload File had the same until it was retired (`upload-file-retired.md`).

## Where does a finished upload go?
- To a server-resolved `json_encode(pg_send_to_url(<list>), JSON_HEX_…)`, not `$('#send_to').val()`: an absolute or `javascript:` `send_to` was followed.
- Pinned by `tests/file_screen_destinations_test.php`.

## Is a blank name refused?
- The All Design Files quick edit (`pg_design_file_form_refusal()`) and the File Manager's file window (before the blocked-name check) refuse a name that is empty or only spaces with "Please enter a name.", like the File Manager's rename (`handle_items.php`).
- `prepare_file_name()` keeps turning a blank name into `file`; uploads and imports need that default.
- Symptom fixed: a rename to spaces renamed the stored file, on disk and in its record, to `file` with no extension; links to it returned 404 and a theme CSS file lost its stylesheet. Pinned by `tests/file_rename_blank_test.php`.

## Where did Edit File go?
- Retired; its Save & Return, Delete, Duplicate and reload rules went with it: `ui/edit-file-retired.md`.
